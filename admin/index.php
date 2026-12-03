<?php
require __DIR__ . '/../includes/functions.php';
require_admin();
$items = db()->query('SELECT * FROM productos ORDER BY id DESC')->fetchAll();
page_head('Panel admin');
?>
<div class="wrap section">
  <div class="section-head"><h1>Panel de administración</h1>
    <span><?php if (is_super()): ?><a class="btn small ghost" href="<?= e(root_url('admin/usuarios.php')) ?>">Usuarios</a><?php endif; ?>
    <?php $pendMay = (int)db()->query('SELECT COUNT(*) FROM mayoreo WHERE atendida=0')->fetchColumn(); ?>
    <a class="btn small ghost" href="<?= e(root_url('admin/mayoreo.php')) ?>">Mayoreo<?= $pendMay ? ' (' . $pendMay . ')' : '' ?></a>
    <a class="btn small ghost" href="<?= e(root_url('admin/colgaderas.php')) ?>">Modelos</a>
    <a class="btn small ghost" href="<?= e(root_url('admin/inspiraciones.php')) ?>">Reseñas</a>
    <a class="btn small" href="<?= e(root_url('admin/producto.php')) ?>">+ Agregar producto</a></span></div>
  <?php $cats = array_values(array_unique(array_column($items, 'categoria'))); sort($cats); ?>
  <div class="filters" id="adminFiltros">
    <input type="search" id="fBuscar" placeholder="Buscar producto por nombre" aria-label="Buscar producto">
    <select id="fCat" aria-label="Categoría">
      <option value="">Todas las categorías</option>
      <?php foreach ($cats as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
    </select>
    <select id="fTipo" aria-label="Tipo">
      <option value="">Todos</option>
      <option value="best">Best Sellers</option>
      <option value="stock">En stock</option>
      <option value="pedido">Bajo pedido</option>
    </select>
  </div>
  <p class="hint" id="fCuenta" data-total="<?= count($items) ?>"><?= count($items) ?> productos</p>
  <div class="table-wrap"><table class="admin" id="adminTabla">
    <tr><th></th><th>Producto</th><th>Categoría</th><th>Precio</th><th>Colores</th><th></th></tr>
    <?php foreach ($items as $p): ?>
    <tr data-nombre="<?= e(mb_strtolower($p['nombre'])) ?>" data-cat="<?= e($p['categoria']) ?>" data-best="<?= $p['mas_vendido'] ? 1 : 0 ?>" data-disp="<?= e($p['disponibilidad'] ?? 'stock') ?>">
      <td class="thumb"><a href="<?= e(root_url('producto.php?id=' . $p['id'])) ?>" title="Ver producto"><?= product_media($p) ?></a></td>
      <td><a class="plink" href="<?= e(root_url('producto.php?id=' . $p['id'])) ?>" title="Ver producto en la tienda"><b><?= e($p['nombre']) ?></b></a><?= $p['mas_vendido'] ? ' <span title="Best Seller">★</span>' : '' ?></td>
      <td><?= e($p['categoria']) ?></td>
      <td><?= money($p['precio']) ?></td>
      <td class="dots"><?php foreach (colores($p) as $c): ?><i style="background:<?= e($c['hex']) ?>" title="<?= e($c['nombre']) ?>"></i><?php endforeach; ?></td>
      <td class="row-actions">
        <a class="btn small ghost" href="<?= e(root_url('admin/producto.php?id=' . $p['id'])) ?>">Editar</a>
        <form method="post" action="<?= e(root_url('admin/eliminar.php')) ?>" data-confirm="¿Eliminar «<?= e($p['nombre']) ?>»? No se puede deshacer." data-ok="Eliminar">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn small danger">Eliminar</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <tr id="fVacio" hidden><td colspan="6" class="hint" style="text-align:center;padding:24px">Ningún producto coincide con el filtro.</td></tr>
  </table></div>
  <nav class="pager" id="adminPager" aria-label="Paginación" hidden></nav>
</div>
<?php page_foot();
