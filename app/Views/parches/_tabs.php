<?php /* Antes del require: $tab = 'ventanas' | 'reportes' | 'registro' */ ?>
<ul class="nav nav-pills gap-1 mb-3">
  <li class="nav-item"><a class="nav-link py-1 <?= $tab === 'ventanas' ? 'active' : '' ?>" href="/parches"><i class="bi bi-calendar-event me-1"></i>Ventanas</a></li>
  <li class="nav-item"><a class="nav-link py-1 <?= $tab === 'reportes' ? 'active' : '' ?>" href="/parches/reportes"><i class="bi bi-file-earmark-pdf me-1"></i>Reportes</a></li>
  <li class="nav-item"><a class="nav-link py-1 <?= $tab === 'registro' ? 'active' : '' ?>" href="/parches/registro"><i class="bi bi-journal-check me-1"></i>Registro</a></li>
  <li class="nav-item"><a class="nav-link py-1" href="/servidores/parches"><i class="bi bi-list-check me-1"></i>Parchados y faltantes</a></li>
  <li class="nav-item ms-auto"><a class="nav-link py-1" href="/ayuda#parches"><i class="bi bi-life-preserver me-1"></i>Cómo se usa</a></li>
</ul>
