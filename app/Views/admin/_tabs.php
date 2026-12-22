<?php /* Pestañas de usuarios y roles. Antes del require: $tab = 'usuarios' | 'roles' */ ?>
<ul class="nav nav-pills mb-3 gap-1">
  <li class="nav-item"><a class="nav-link <?= $tab === 'usuarios' ? 'active' : '' ?>" href="/admin/usuarios"><i class="bi bi-people me-1"></i>Usuarios</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'roles' ? 'active' : '' ?>" href="/admin/roles"><i class="bi bi-person-gear me-1"></i>Roles y permisos</a></li>
</ul>
