<?php
// Shikata · programador: lanza las programaciones que ya tocaron. Va en el crontab del usuario que corre la app, cada minuto:
//   * * * * * php /ruta/shikata/bin/programador.php >> /ruta/shikata/storage/programador.log 2>&1
declare(strict_types=1);
define('ATL_CLI', 1);
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Programador;

$lock = fopen(BASE_PATH . '/storage/programador.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(0);   // la vuelta anterior sigue: no se encima
file_put_contents(BASE_PATH . '/storage/programador.latido', (string) time());
try {
    foreach (Programador::tick() as $l) echo '[' . date('Y-m-d H:i:s') . "] $l\n";
    foreach (\App\Services\Parches::vigilar() as $l) echo '[' . date('Y-m-d H:i:s') . "] $l\n";   // descargas programadas y servidores que perdieron la conexión
    if ($l = \App\Services\ParchesReporte::revisionDiaria()) echo '[' . date('Y-m-d H:i:s') . "] $l\n";
    foreach (\App\Core\Database::all("SELECT DISTINCT cuenta_id c FROM acc_excepciones WHERE vencida = 0 AND vence < date('now','localtime')") as $x)
        if ($n = \App\Services\Accesos::vencerExcepciones((int) $x['c'])) echo '[' . date('Y-m-d H:i:s') . "] Cuentas autorizadas: $n permiso(s) vencido(s), regresaron a la lista general\n";
    foreach (\App\Services\AvisoDuenos::tick() as $l) echo '[' . date('Y-m-d H:i:s') . "] $l\n";   // correo a los dueños de cuentas autorizadas por vencer
    \App\Services\Cadena::sellar();
    if ($l = \App\Services\Cadena::retencionDiaria()) echo '[' . date('Y-m-d H:i:s') . "] $l\n";   // eventos del vCenter: 90 días
    if ($l = \App\Services\Cadena::revisionDiaria()) echo '[' . date('Y-m-d H:i:s') . "] $l\n";
} catch (Throwable $e) {
    echo '[' . date('Y-m-d H:i:s') . '] ✖ ' . $e->getMessage() . "\n";
}
flock($lock, LOCK_UN);
