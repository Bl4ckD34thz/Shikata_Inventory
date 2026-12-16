<?php
/**
 * Reportes de parches guardados (van cifrados en storage/reportes). Se corre con la cuenta de Shikata.
 *   php bin/reportes_parches.php cifrar                     cifra los emitidos antes de que existiera el cifrado
 *   php bin/reportes_parches.php revisar                    abre todos y comprueba huella y firma
 *   php bin/reportes_parches.php abrir FOLIO salida.pdf     saca uno como PDF normal
 */
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/bootstrap.php';
use App\Core\Database as DB;
use App\Services\ParchesReporte as R;

switch ($argv[1] ?? '') {
    case 'cifrar':
        $h = R::cifrarPendientes(); echo 'Cifrados: ' . (implode(', ', $h) ?: 'ninguno pendiente') . "\n";   // sigue a revisar
    case 'revisar':
        $mal = 0;
        foreach (DB::all('SELECT * FROM parches_reportes ORDER BY id') as $r) { $x = R::revisar($r); $mal += $x['ok'] ? 0 : 1; echo ($x['ok'] ? '✔ ' : '✖ ') . $r['folio'] . (str_ends_with(R::ruta($r), '.shk') ? ' [cifrado] ' : ' [SIN CIFRAR] ') . $x['motivo'] . "\n"; }
        exit($mal ? 1 : 0);
    case 'abrir':
        $r = DB::one('SELECT * FROM parches_reportes WHERE folio = ?', [$argv[2] ?? '']); $s = $argv[3] ?? '';
        if (!$r || $s === '' || file_exists($s)) { fwrite(STDERR, !$r ? "No existe ese folio.\n" : "Indica un archivo de salida que no exista.\n"); exit(1); }
        $x = R::revisar($r); if (!$x['ok']) { fwrite(STDERR, "✖ {$x['motivo']}\n"); exit(1); }
        umask(0077); file_put_contents($s, $x['pdf']); echo "✔ $s · SHA-256 {$x['sha256']}\n"; exit(0);
    default: fwrite(STDERR, "Uso: php bin/reportes_parches.php cifrar | revisar | abrir FOLIO salida.pdf\n"); exit(1);
}
