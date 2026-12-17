<?php
namespace App\Core;

class Controller
{
    public function render(string $__plantilla, array $datos = []): void
    {
        extract($datos, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/app/Views/' . $__plantilla . '.php';
        $contenido = ob_get_clean();
        ob_start();
        require BASE_PATH . '/app/Views/layout/main.php';
        self::enviar(\App\Services\Tema::nombrarHtml(I18n::html(ob_get_clean())));
    }

    /**
     * Manda la página comprimida si el navegador lo acepta: las listas de toda la flota pesan ~1 MB y por un túnel o una VPN se nota.
     * Solo el HTML; los Excel, PDF, CSV y respaldos salen tal cual (mandan su propio Content-Length).
     */
    private static function enviar(string $html): void
    {
        if (!headers_sent() && !ob_get_length() && !ini_get('zlib.output_compression') && function_exists('gzencode')) {
            header('Vary: Accept-Encoding, Cookie');
            if (strlen($html) > 2048 && acepta_gzip() && ($z = gzencode($html, 5)) !== false) {
                header('Content-Encoding: gzip');
                header('Content-Length: ' . strlen($z));
                $html = $z;
            }
        }
        echo $html;
    }

    /** Página completa sin el layout (login, instalación) */
    public function renderSolo(string $__plantilla, array $datos = []): void
    {
        extract($datos, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/app/Views/' . $__plantilla . '.php';
        self::enviar(\App\Services\Tema::nombrarHtml(I18n::html(ob_get_clean())));
    }

    public function redirect(string $ruta, array $q = []): never
    {
        header('Location: ' . url($ruta, $q));
        exit;
    }

    protected function json(mixed $datos): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function csv(string $nombre, array $encabezados, iterable $filas): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel respete acentos
        fputcsv($out, $encabezados, ',', '"', '');
        // Inyección de fórmulas: un nombre de VM o una nota que empiece con = + - @ se ejecutaría como fórmula en Excel
        $seguro = fn($v) => is_string($v) && $v !== '' && preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric($v) ? "'" . $v : $v;
        foreach ($filas as $f) fputcsv($out, array_map($seguro, array_values($f)), ',', '"', '');
        exit;
    }

    protected function input(string $k, mixed $def = null): mixed
    {
        $v = $_POST[$k] ?? $_GET[$k] ?? $def;
        return is_string($v) ? trim($v) : $v;
    }

    protected function id(): int
    {
        return (int) ($this->input('id') ?? 0);
    }
}
