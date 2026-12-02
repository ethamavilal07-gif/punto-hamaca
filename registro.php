<?php
require __DIR__ . '/includes/functions.php';
if (user()) redirect('tienda.php');
// Nombre de cada campo, en el orden del formulario (para decir cuál falta)
const REG_CAMPOS = [
    'nombre' => 'Nombre', 'apellido' => 'Apellido', 'usuario' => 'Usuario', 'correo' => 'Correo', 'celular' => 'Celular',
    'password' => 'Contraseña', 'password2' => 'Repetir contraseña', 'calle' => 'Calle', 'numero' => 'Número', 'colonia' => 'Colonia',
    'cp' => 'Código postal', 'ciudad' => 'Ciudad o municipio', 'estado' => 'Estado', 'acepto' => 'Aceptar términos y privacidad',
];
$faltan = [];
$mal = [];
$err = '';
$v = ['nombre' => '', 'apellido' => '', 'usuario' => '', 'correo' => ''];
$dv = []; // datos de la dirección para volver a mostrarlos si hay un error
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['nombre'] = mb_substr(trim(preg_replace('/\s+/', ' ', $_POST['nombre'] ?? '')), 0, 60);
    $v['apellido'] = mb_substr(trim(preg_replace('/\s+/', ' ', $_POST['apellido'] ?? '')), 0, 60);
    $v['usuario'] = trim($_POST['usuario'] ?? '');
    $v['correo'] = mb_strtolower(trim($_POST['correo'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $cel = celular_normalizar((string)($_POST['celular'] ?? ''));
    $pass2 = $_POST['password2'] ?? '';
    $dv = $_POST;
    // La dirección predeterminada la recibe la persona que se registra
    [$dir, $errDir] = dir_validar(array_merge($_POST, ['recibe' => trim($v['nombre'] . ' ' . $v['apellido']) ?: '-']));

    // Se revisan TODOS los campos para avisar de una vez cuáles faltan o están mal
    $faltan = [];   // campo => mensaje (vacío)
    $mal = [];      // campo => mensaje (lleno pero incorrecto)
    $vacio = fn($k) => trim((string)($_POST[$k] ?? '')) === '';
    foreach (array_keys(REG_CAMPOS) as $k) {
        if ($k === 'celular' || $k === 'acepto') continue; // celular es opcional
        if ($vacio($k)) $faltan[$k] = 'Falta este campo.';
    }
    foreach (['nombre', 'apellido', 'calle', 'numero', 'colonia', 'ciudad'] as $k) {
        if (!mb_check_encoding((string)($_POST[$k] ?? ''), 'UTF-8')) $mal[$k] = 'Tiene caracteres no válidos.';
    }
    if (!isset($faltan['usuario']) && !preg_match('/^[\w.\-]{3,30}$/u', $v['usuario'])) $mal['usuario'] = 'De 3 a 30 caracteres, sin espacios (letras, números, . _ -).';
    if (!isset($faltan['correo']) && (mb_strlen($v['correo']) > 120 || !filter_var($v['correo'], FILTER_VALIDATE_EMAIL))) $mal['correo'] = 'Escribe un correo válido, como nombre@correo.com.';
    if ($cel === null) $mal['celular'] = 'Debe tener 10 dígitos (ej. 322 123 4567).';
    if (!isset($faltan['password']) && (strlen($pass) < 8 || strlen($pass) > 200 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass))) $mal['password'] = 'Mínimo 8 caracteres, con letras y números.';
    if (!isset($faltan['password2']) && $pass !== $pass2) $mal['password2'] = 'Las contraseñas no coinciden.';
    if (!isset($faltan['cp']) && !preg_match('/^\d{5}$/', trim((string)($_POST['cp'] ?? '')))) $mal['cp'] = 'Debe tener 5 dígitos.';
    if (!isset($faltan['estado']) && !in_array(trim((string)$_POST['estado']), estados_mx(), true)) $mal['estado'] = 'Elige un estado de la lista.';
    if (empty($_POST['acepto'])) $faltan['acepto'] = 'Debes aceptarlos para registrarte.';

    if (!csrf_ok()) $err = 'Sesión expirada, intenta de nuevo.';
    elseif (!$faltan && !$mal) {
        // ¿Usuario o correo ya registrados? Se indica cuál de los dos
        $st = db()->prepare('SELECT SUM(usuario=?) u, SUM(correo=?) c FROM usuarios WHERE usuario=? OR correo=?');
        $st->execute([$v['usuario'], $v['correo'], $v['usuario'], $v['correo']]);
        $dup = $st->fetch();
        if (!empty($dup['u'])) $mal['usuario'] = 'Ese usuario ya está registrado, elige otro.';
        if (!empty($dup['c'])) $mal['correo'] = 'Ese correo ya está registrado.';
    }
    if ($err === '' && ($faltan || $mal)) {
        $nombres = fn(array $a) => implode(', ', array_map(fn($k) => REG_CAMPOS[$k], array_keys(array_intersect_key(REG_CAMPOS, $a))));
        $partes = [];
        if ($faltan) $partes[] = (count($faltan) === 1 ? 'Falta: ' : 'Faltan: ') . $nombres($faltan) . '.';
        if ($mal) $partes[] = 'Revisa: ' . $nombres($mal) . '.';
        $err = implode(' ', $partes);
    }
    if ($err === '' && $errDir) $err = $errDir; // cualquier otra validación de la dirección

    if ($err === '') {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO usuarios (usuario,correo,password,rol,nombre,apellido,celular) VALUES (?,?,?,'cliente',?,?,?)")
                    ->execute([$v['usuario'], $v['correo'], password_hash($pass, PASSWORD_DEFAULT), $v['nombre'], $v['apellido'], $cel]);
                $id = (int)$pdo->lastInsertId();
                dir_guardar($id, $dir, true); // dirección predeterminada
                $pdo->commit();
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                // Dos registros simultáneos: la base de datos (índice único) rechaza el segundo
                if ($ex->getCode() !== '23000') throw $ex;
                $err = 'Ese usuario o correo ya está registrado.';
            }
        if ($err === '') {
            merge_guest_favs($id);
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => $id, 'usuario' => $v['usuario'], 'rol' => 'cliente'];
            flash('¡Cuenta creada! Ya puedes guardar favoritos, dejar reseñas y pedir con tu dirección.');
            $next = safe_next($_SESSION['next'] ?? null); // p. ej. volver al producto que quería reseñar
            unset($_SESSION['next']);
            if ($next) { header('Location: ' . $next); exit; }
            redirect('tienda.php');
        }
    }
}
page_head('Crear cuenta');
?>
<div class="wrap auth">
  <form class="box" method="post" style="max-width:520px" data-validar="registro" data-errores="<?= e(json_encode((object)($faltan + $mal), JSON_UNESCAPED_UNICODE)) ?>">
    <h1>Crear cuenta</h1>
    <?php if ($err): ?><p class="error" data-ms="9000"><?= e($err) ?></p><?php endif; ?>
    <?= csrf_field() ?>
    <div class="two">
      <label>Nombre<input name="nombre" required maxlength="60" value="<?= e($v['nombre']) ?>" autocomplete="given-name"></label>
      <label>Apellido<input name="apellido" required maxlength="60" value="<?= e($v['apellido']) ?>" autocomplete="family-name"></label>
    </div>
    <label>Usuario<input name="usuario" required maxlength="30" value="<?= e($v['usuario']) ?>" autocomplete="username"></label>
    <label>Correo<input type="email" name="correo" required maxlength="120" value="<?= e($v['correo']) ?>" autocomplete="email"></label>
    <label>Celular <small class="hint">(opcional, 10 dígitos; lo usamos para coordinar tu entrega)</small><input name="celular" type="tel" inputmode="numeric" maxlength="16" value="<?= e($_POST['celular'] ?? '') ?>" placeholder="322 123 4567" autocomplete="tel-national"></label>
    <label>Contraseña (mín. 8, con letras y números)<input type="password" name="password" required minlength="8" maxlength="200" autocomplete="new-password"></label>
    <label>Repetir contraseña<input type="password" name="password2" required minlength="8" maxlength="200" autocomplete="new-password"></label>

    <fieldset class="addr-fs"><legend>Dirección de entrega (será tu dirección predeterminada)</legend>
      <?php dir_campos($dv, '', false); ?>
    </fieldset>

    <label class="chk"><input type="checkbox" name="acepto" value="1" required data-msg="Debes aceptar los Términos y condiciones y el Aviso de privacidad.">
      <span>Acepto los <a href="<?= e(root_url('terminos.php')) ?>" target="_blank">Términos y condiciones</a> y el <a href="<?= e(root_url('privacidad.php')) ?>" target="_blank">Aviso de privacidad</a>.</span></label>
    <button class="btn">Registrarme</button>
    <p class="hint">¿Ya tienes cuenta? <a href="<?= e(root_url('login.php')) ?>">Ingresa</a></p>
  </form>
</div>
<?php page_foot();
