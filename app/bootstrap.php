<?php
declare(strict_types=1);

date_default_timezone_set('America/Mexico_City');
define('BASE_PATH', dirname(__DIR__));
umask(0077);   // todo lo que Shikata crea (base, logs, respaldos, temporales) queda solo para su usuario

spl_autoload_register(function (string $clase): void {
    if (str_starts_with($clase, 'App\\')) {
        $ruta = BASE_PATH . '/app/' . str_replace('\\', '/', substr($clase, 4)) . '.php';
        if (is_file($ruta)) require $ruta;
    }
});

require BASE_PATH . '/app/Core/helpers.php';
App\Core\Config::cargar(BASE_PATH . '/config/config.php');

// Detrás de nginx/Apache con HTTPS (proxy_pass a 127.0.0.1): solo si la petición viene de la misma máquina y trae
// el secreto que el proxy pone en X-Shikata-Proxy ('proxy_secreto' en config/config.php), se toma como HTTPS
// (cookie Secure + HSTS) y la IP real del cliente (bitácora y freno de intentos por IP). Sin el secreto no cambia nada.
if (PHP_SAPI !== 'cli' && ($secreto = (string) App\Core\Config::get('proxy_secreto', '')) !== ''
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && hash_equals($secreto, (string) ($_SERVER['HTTP_X_SHIKATA_PROXY'] ?? ''))) {
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') $_SERVER['HTTPS'] = 'on';
    $ipReal = trim((string) ($_SERVER['HTTP_X_REAL_IP'] ?? ''));
    if (filter_var($ipReal, FILTER_VALIDATE_IP)) $_SERVER['REMOTE_ADDR'] = $ipReal;
}
App\Core\Database::migrar();
