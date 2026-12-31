<?php
namespace App\Services;

use App\Core\{Auth, Database as DB};

/**
 * Temas de la interfaz y ajustes generales.
 *  - De fábrica: claro, oscuro, Empresarial, Cristal y Cristal oscuro (su CSS está en public/assets).
 *  - Propios: una carpeta en storage/temas/<clave>/ con tema.json e imágenes. Su CSS sale del tema Empresarial con otros colores.
 *    Viven en storage/ (nunca en el código), así que la marca de una empresa no se publica.
 * El tema global lo fija un administrador. Lo que escoge cada quien dura su sesión: al volver a entrar regresa el global.
 * Los reportes usan siempre el tema global, para que no cambien según quién los genere.
 */
class Tema
{
    /** clave => [nombre, base de Bootstrap, ícono] */
    public const FABRICA = [
        'light' => ['Claro', 'light', 'sun'], 'dark' => ['Oscuro', 'dark', 'moon-stars'],
        'empresa' => ['Empresarial', 'light', 'briefcase'], 'glass' => ['Cristal', 'light', 'droplet-half'], 'glassdark' => ['Cristal oscuro', 'dark', 'droplet-fill'],
    ];
    /** Temas que ya no existen: si uno era el global, cuál lo sustituye */
    private const RETIRADOS = ['shikata' => 'dark', 'auto' => 'empresa'];
    /** Imágenes de un tema propio: clave => [nombre, para qué sirve] */
    public const IMAGENES = [
        'favicon' => ['Ícono de la pestaña', 'ICO o PNG cuadrado; se ve en 16 y 32 px'],
        'emblema' => ['Emblema', 'PNG cuadrado con transparencia, 512 px o más: menú colapsado y encabezado de los PDF'],
        'logo_claro' => ['Logo para fondo oscuro', 'PNG con transparencia, 1200 px de ancho: menú, acceso y portada de reportes'],
        'logo_oscuro' => ['Logo para fondo claro', 'PNG con transparencia, 1200 px de ancho: acceso en celular'],
        'fondo_login' => ['Fondo del acceso', '1536 × 1024, oscuro, con el dibujo a la derecha'],
        'fondo_portada' => ['Portada de los reportes', '1536 × 1024, oscura, con el dibujo a la derecha'],
    ];
    public const COLORES = ['primario' => ['Color principal', '#c8102e'], 'menu' => ['Menú lateral y fondos oscuros', '#121418']];
    public const TEXTOS = ['producto' => ['Nombre del producto', 40], 'distintivo' => ['Texto junto al logo', 20], 'titulo' => ['Título del acceso', 60], 'titulo2' => ['Segunda línea del título', 60], 'descripcion' => ['Descripción del acceso', 260], 'leyenda' => ['Leyenda bajo el logo', 60]];
    public const MENUS = ['clasico' => 'Clásico: una lista', 'consola' => 'Consola: secciones a la izquierda y sus opciones al lado'];
    public const PIE = 'Información confidencial · uso interno';
    private const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico'];
    private const TIPOS = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon'];
    private static ?array $aj = null;
    private static ?array $propios = null;

    // ------------------------------------------------------------------ ajustes
    public static function ajustes(): array
    {
        if (self::$aj === null) {
            self::$aj = [];
            foreach (DB::all('SELECT clave, valor FROM app_ajustes') as $r) self::$aj[$r['clave']] = $r['valor'];
        }
        return self::$aj;
    }

    public static function fijar(string $clave, string $valor): void
    {
        DB::run("INSERT INTO app_ajustes (clave, valor, cambiado_por) VALUES (?, ?, ?)
                 ON CONFLICT (clave) DO UPDATE SET valor = excluded.valor, cambiado_por = excluded.cambiado_por, cambiado_en = datetime('now','localtime')",
            [$clave, $valor, Auth::usuario()['usuario'] ?? null]);
        self::$aj = null;
    }

    // ------------------------------------------------------------------ temas
    public static function dir(): string { return BASE_PATH . '/storage/temas'; }
    public static function claveValida(string $c): bool { return (bool) preg_match('/^[a-z][a-z0-9-]{1,30}$/', $c); }

    /** Temas propios: clave => [nombre, colores, textos] */
    public static function propios(): array
    {
        if (self::$propios !== null) return self::$propios;
        $r = [];
        foreach (glob(self::dir() . '/*/tema.json') ?: [] as $f) {
            $c = basename(dirname($f)); $j = json_decode((string) @file_get_contents($f), true);
            if (!self::claveValida($c) || isset(self::FABRICA[$c]) || !is_array($j)) continue;
            $col = [];
            foreach (self::COLORES as $k => [, $def]) $col[$k] = preg_match('/^#[0-9a-f]{6}$/i', (string) ($j['colores'][$k] ?? '')) ? strtolower($j['colores'][$k]) : $def;
            $txt = [];
            foreach (self::TEXTOS as $k => $_) $txt[$k] = is_string($j['textos'][$k] ?? null) ? $j['textos'][$k] : '';
            $r[$c] = ['nombre' => is_string($j['nombre'] ?? null) && $j['nombre'] !== '' ? $j['nombre'] : $c, 'colores' => $col, 'textos' => $txt, 'menu' => isset(self::MENUS[$j['menu'] ?? '']) ? $j['menu'] : 'clasico'];
        }
        return self::$propios = $r;
    }

    /** Todos: clave => [nombre, base, ícono, propio?] */
    public static function todos(): array
    {
        $r = [];
        foreach (self::propios() as $c => $t) $r[$c] = [$t['nombre'], 'light', 'palette', true];
        foreach (self::FABRICA as $c => [$n, $b, $i]) $r[$c] = [$n, $b, $i, false];
        return $r;
    }

    public static function global(): string
    {
        $g = self::ajustes()['tema_global'] ?? 'empresa';
        if (!isset(self::todos()[$g])) $g = self::RETIRADOS[$g] ?? 'empresa';
        return $g;
    }

    /** Los que puede escoger un usuario. El global siempre está. */
    public static function permitidos(): array
    {
        $ocultos = json_decode(self::ajustes()['temas_ocultos'] ?? '[]', true) ?: [];
        return array_filter(self::todos(), fn($c) => $c === self::global() || !in_array($c, $ocultos, true), ARRAY_FILTER_USE_KEY);
    }

    // ------------------------------------------------------------------ imágenes
    public static function imagen(string $clave, string $img): ?string
    {
        if (!self::claveValida($clave) || !isset(self::IMAGENES[$img])) return null;
        foreach (self::TIPOS as $ext => $_) if (is_file($f = self::dir() . "/$clave/$img.$ext")) return $f;
        return null;
    }

    public static function url(string $clave, string $img): ?string
    {
        $f = self::imagen($clave, $img);
        return $f ? "/tema/imagen?t=$clave&i=$img&v=" . dechex((int) filemtime($f)) : null;
    }

    /** Guarda una imagen subida. Devuelve el error o null. Sin SVG: puede traer código. */
    public static function guardarImagen(string $clave, string $img, array $f): ?string
    {
        $n = self::IMAGENES[$img][0];
        if ($f['error'] !== UPLOAD_ERR_OK) return "$n: " . ($f['error'] === UPLOAD_ERR_INI_SIZE ? 'pesa más de 2 MB.' : 'no llegó completa.');
        if ($f['size'] > 2 * 1024 * 1024) return "$n: pesa más de 2 MB.";
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $dim = @getimagesize($f['tmp_name']); $ext = self::MIMES[$mime] ?? null;
        if (!$ext || !$dim || ($ext === 'ico' && $img !== 'favicon')) return "$n: solo PNG, JPG o WebP" . ($img === 'favicon' ? ' (o ICO).' : '.');
        if ($dim[0] < 16 || $dim[1] < 16 || $dim[0] > 4096 || $dim[1] > 4096) return "$n: la medida debe estar entre 16 y 4096 px.";
        $d = self::dir() . "/$clave"; $tmp = "$d/.$img." . bin2hex(random_bytes(4));
        if (!move_uploaded_file($f['tmp_name'], $tmp)) return "$n: no se pudo guardar.";
        @chmod($tmp, 0640);
        self::quitarImagen($clave, $img);
        return rename($tmp, "$d/$img.$ext") ? null : "$n: no se pudo guardar.";
    }

    public static function quitarImagen(string $clave, string $img): void { while ($f = self::imagen($clave, $img)) if (!@unlink($f)) return; }

    public static function servirImagen(string $clave, string $img): never
    {
        $f = self::imagen($clave, $img);
        if (!$f) { http_response_code(404); exit; }
        self::cache(); header('Content-Type: ' . self::TIPOS[pathinfo($f, PATHINFO_EXTENSION)]);
        header("Content-Security-Policy: default-src 'none'"); header('Content-Length: ' . filesize($f));
        readfile($f); exit;
    }

    public static function servirCss(string $clave): never
    {
        $css = isset(self::propios()[$clave]) ? self::css($clave) : '';
        if ($css === '') { http_response_code(404); exit; }
        self::cache(); header('Content-Type: text/css; charset=UTF-8'); header('Vary: Accept-Encoding');
        if (acepta_gzip() && ($z = gzencode($css, 5)) !== false) { header('Content-Encoding: gzip'); $css = $z; }
        header('Content-Length: ' . strlen($css)); echo $css; exit;
    }

    private static function cache(): void
    {
        session_write_close(); header_remove('Pragma'); header_remove('Expires');
        header('Cache-Control: ' . (isset($_GET['v']) ? 'public, max-age=31536000, immutable' : 'no-cache'));
    }

    public static function guardar(string $clave, string $nombre, array $colores, array $textos, string $menu = 'clasico'): void
    {
        $d = self::dir() . "/$clave"; if (!is_dir($d) && !mkdir($d, 0750, true)) throw new \RuntimeException('No se pudo crear la carpeta del tema.');
        $tmp = "$d/.tema." . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode(['nombre' => $nombre, 'colores' => $colores, 'textos' => $textos, 'menu' => $menu], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        rename($tmp, "$d/tema.json"); self::$propios = null;
    }

    public static function borrar(string $clave): void
    {
        if (!isset(self::propios()[$clave])) return;
        foreach (array_keys(self::IMAGENES) as $i) self::quitarImagen($clave, $i);
        @unlink(self::dir() . "/$clave/tema.json"); @rmdir(self::dir() . "/$clave"); self::$propios = null;
    }

    // ------------------------------------------------------------------ CSS de un tema propio
    public static function rgb(string $hex): array { return array_map('hexdec', str_split(ltrim($hex, '#'), 2)); }

    /** Mezcla con blanco (p > 0) o negro (p < 0) */
    private static function tono(string $hex, float $p): string
    {
        $a = $p > 0 ? 255 : 0; $p = abs($p);
        return '#' . implode('', array_map(fn($v) => sprintf('%02x', (int) round($v + ($a - $v) * $p)), self::rgb($hex)));
    }

    /** Contraste WCAG entre dos colores */
    private static function contraste(string $a, string $b): float
    {
        $l = function (string $h) { [$r, $g, $b] = array_map(fn($v) => ($v /= 255) <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, self::rgb($h)); return .2126 * $r + .7152 * $g + .0722 * $b; };
        [$x, $y] = [$l($a), $l($b)];
        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    /** El color principal, oscurecido lo necesario para que el texto blanco encima (y él sobre blanco) se lea: 4.5 a 1 */
    public static function legible(string $hex): string
    {
        for ($i = 0; $i < 20 && self::contraste($hex, '#ffffff') < 4.5; $i++) $hex = self::tono($hex, -.05);
        return $hex;
    }

    public static function urlCss(string $clave): string
    {
        $t = 0;
        foreach ([...self::FUENTES_CSS, '/app/Services/Tema.php'] as $f) $t = max($t, (int) @filemtime(BASE_PATH . $f));
        foreach (glob(self::dir() . "/$clave/*") ?: [] as $f) $t = max($t, (int) @filemtime($f));
        return "/tema/css?t=$clave&v=" . dechex($t);
    }

    private const FUENTES_CSS = ['/public/assets/shikata-empresarial.css', '/public/assets/shikata-ui.css', '/public/assets/shikata-menu.css', '/public/assets/atalaya-login.css'];

    public static function css(string $clave): string
    {
        $t = self::propios()[$clave] ?? null; if (!$t) return '';
        $vivo = $t['colores']['primario']; $p = self::legible($vivo); $m = $t['colores']['menu'];
        $css = '';
        foreach (self::FUENTES_CSS as $f) $css .= self::soloEmpresa(preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(BASE_PATH . $f)));
        $o = self::tono($p, -.18); $oo = self::tono($p, -.4); $r = implode(',', self::rgb($p));
        $css = str_ireplace(
            ['#c8102e', '#d9163a', '#e11d2e', '#e11d48', '#ff3b4e', '#ff4d5e', '#b00d27', '#a50d24', '#7f0a1c', '#fdf1f3', '#fcf4f5', '#121418', '#1d2026', '#0a0b0e', '#08132b', '#0a0a0c', 'rgba(200,16,46,', '200,16,46', '200, 16, 46', '225,29,72', 'atalaya-empresa'],
            [$p, $p, $vivo, $vivo, $vivo, $vivo, $o, $o, $oo, self::tono($vivo, .93), self::tono($vivo, .95), $m, self::tono($m, .05), self::tono($m, -.25), self::tono($m, -.3), $m, "rgba($r,", $r, $r, implode(',', self::rgb($vivo)), "atalaya-$clave"], $css);
        $s = "[data-theme=\"atalaya-$clave\"]"; $u = fn($i) => ($x = self::url($clave, $i)) ? "url('$x')" : null;
        if ($l = $u('logo_claro')) $css .= "$s .atl-brand-full .atl-logo-full{display:none!important}$s .atl-brand-full::before{content:'';display:block;width:150px;height:56px;background:$l center/contain no-repeat}"
            . "$s .atl-hero-top{height:clamp(60px,10vh,96px);width:min(100%,300px);margin:0;background-image:$l;background-position:left center;filter:none}"
            . "$s .atl-mobile-brand .atl-logo-full{display:none!important}$s .atl-mobile-brand::before{content:'';width:200px;height:56px;background:$l center/contain no-repeat}$s .atl-mobile-brand{background:$m}";
        if ($l = $u('logo_oscuro')) $css .= "$s .atl-mobile-brand{background:none;justify-content:flex-start;padding:0}$s .atl-mobile-brand .atl-logo-full{display:none!important}$s .atl-mobile-brand::before{content:'';width:180px;height:56px;background:$l left center/contain no-repeat}";
        if ($l = $u('emblema')) $css .= "@media (min-width:992px){" . "{$s}:not([data-menu=\"consola\"]) .sidebar-collapse .app-sidebar:not(:hover) .atl-brand-full::before{width:38px;height:38px;background-image:$l}}";
        if ($l = $u('fondo_login')) $css .= "$s .atl-hero{background:linear-gradient(90deg,$m 0%,{$m}d9 45%,{$m}00 80%),$l right bottom/auto 66% no-repeat,$m}$s #atlRadar{display:none}$s .atl-hero::after{display:none}";
        if (self::url($clave, 'logo_claro') && $t['textos']['distintivo'] !== '') $css .= self::marcaCss($clave, $s, $t['textos']['distintivo'], $vivo);
        $css .= "$s .atl-leyenda{display:block}$s .atl-hero-main h1 span{color:$vivo}";
        return $css;
    }

    /** Logo y nombre del producto en una sola línea («logo Producto»), con la misma altura de letra */
    private static function marcaCss(string $clave, string $s, string $txt, string $vivo): string
    {
        $d = @getimagesize((string) self::imagen($clave, 'logo_claro')); $r = $d ? $d[0] / max(1, $d[1]) : 3;
        $c = "'" . implode('', array_map(fn($x) => '\\' . dechex(mb_ord($x)) . ' ', mb_str_split($txt))) . "'";   // escapado: es texto libre
        $u = self::url($clave, 'logo_claro'); $o = self::url($clave, 'logo_oscuro');
        $caja = fn(string $q, float $h, string $img, string $color) => "$s {$q}::before{content:'';display:block;flex:none;width:" . round($h * $r, 1) . "px;height:{$h}px;background:url('$img') center/contain no-repeat}"
            . "$s {$q}::after{content:$c;display:block;position:relative;top:" . round($h * -.083, 1) . "px;font:300 " . round($h * .97, 1) . "px/1 Inter,system-ui,sans-serif;letter-spacing:-.045em;white-space:nowrap;color:$color}";
        return "$s .atl-hero-top{display:flex;align-items:flex-start;gap:12px;background:none;height:auto;width:auto}" . $caja('.atl-hero-top', 62, $u, '#fff')
            . "$s .atl-brand-full{align-items:flex-start;gap:5px}" . $caja('.atl-brand-full', 27, $u, '#fff')
            . ($o ? "$s .atl-mobile-brand{align-items:flex-start;gap:8px}" . $caja('.atl-mobile-brand', 42, $o, '#29292b') : '')
            . "$s .atl-form-box h2{font-size:clamp(1.35rem,1.6vw,1.6rem)}$s .atl-leyenda{margin-top:-.2rem}";
    }

    /** Deja solo las reglas (y las partes del selector) del tema Empresarial, también dentro de @media */
    private static function soloEmpresa(string $css): string
    {
        $out = ''; $n = strlen($css); $i = 0;
        while ($i < $n && ($a = strpos($css, '{', $i)) !== false) {
            $sel = trim(substr($css, $i, $a - $i)); $prof = 1; $j = $a + 1;
            while ($j < $n && $prof) { $prof += $css[$j] === '{' ? 1 : ($css[$j] === '}' ? -1 : 0); $j++; }
            $cuerpo = substr($css, $a + 1, $j - $a - 2); $i = $j;
            if (str_starts_with($sel, '@media') || str_starts_with($sel, '@supports')) { $x = self::soloEmpresa($cuerpo); if ($x !== '') $out .= "$sel{{$x}}"; continue; }
            if ($sel === '' || $sel[0] === '@') continue;
            $partes = array_filter(preg_split('/,(?![^()]*\))/', $sel), fn($q) => str_contains($q, '"atalaya-empresa"'));
            if ($partes) $out .= implode(',', array_map('trim', $partes)) . '{' . trim($cuerpo) . "}\n";
        }
        return $out;
    }

    // ------------------------------------------------------------------ página
    /** Marca de esta sesión: lo que escogió el usuario solo vale mientras sea la misma. Vacía en el acceso (siempre el global). */
    private static function sesion(): string
    {
        return empty($_SESSION['uid']) ? '' : substr(hash('sha256', 'tema|' . ($_SESSION['sk'] ?? '') . '|' . ($_SESSION['inicio'] ?? '')), 0, 16);
    }

    /** El tema de esta petición: el que escogió el usuario en su sesión (cookie) o el global */
    public static function actual(): string
    {
        [$s, $m] = explode('.', (string) ($_COOKIE['shikata_tema'] ?? ''), 2) + ['', ''];
        return self::sesion() !== '' && hash_equals(self::sesion(), $s) && isset(self::permitidos()[$m]) ? $m : self::global();
    }

    // ------------------------------------------------------------------ nombre del producto
    public static function producto(string $tema): string { return (self::propios()[$tema]['textos']['producto'] ?? '') ?: 'Shikata'; }

    /** Cambia «Shikata» por el nombre del producto; no toca rutas, comandos ni lo que ya lo trae */
    public static function nombrar(string $t, ?string $p = null): string
    {
        $p ??= self::producto(self::global());
        if ($p === 'Shikata' || stripos($t, 'shikata') === false) return $t;
        $i = strpos($p, 'Shikata'); $antes = $i ? '(?<!' . preg_quote(substr($p, 0, $i), '/') . ')' : '';
        return preg_replace_callback('/(?<![\w.\/-])' . $antes . '(?:Shikata|SHIKATA)(?![\w-]|\.\w)/u', fn() => $p, $t) ?? $t;
    }

    /** Lo mismo en una página ya armada, solo en el texto visible */
    public static function nombrarHtml(string $html): string
    {
        $p = self::producto(self::actual()); if ($p === 'Shikata') return $html;
        $x = preg_split('#(<(?:script|style|pre|code|textarea)\b.*?</(?:script|style|pre|code|textarea)>|<[^>]*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($x === false) return $html;
        foreach ($x as $i => $t) if ($i % 2 === 0 && $t !== '') $x[$i] = self::nombrar($t, e($p));
        return implode('', $x);
    }

    /** Lo que va en <head> antes del CSS: fija el tema y el ícono de la pestaña sin parpadeo */
    /** ¿El tema global es propio? Los de fábrica comparten el acceso corporativo; un tema propio conserva el suyo. */
    public static function globalPropio(): bool { return isset(self::propios()[self::global()]); }

    public static function cabeza(bool $acceso = false): string
    {
        $ico = '/assets/shikata-icon.png?v=' . dechex((int) @filemtime(BASE_PATH . '/public/assets/shikata-icon.png'));
        $g = self::global(); $m = self::actual(); $t = []; $pr = self::propios(); $lista = self::permitidos();
        if ($acceso) { $g = $m = self::globalPropio() ? $g : 'empresa'; $lista = [$m => self::todos()[$m]]; }
        foreach ($lista as $c => [$n, $b, $i, $propio]) $t[$c] = ['n' => self::producto($c), 'e' => $propio ? $pr[$c]['menu'] : 'clasico', 'b' => $b, 'i' => $i, 'p' => $propio, 'f' => ($propio ? self::url($c, 'favicon') ?? self::url($c, 'emblema') : null) ?? $ico];
        $d = json_encode(['g' => $g, 'm' => $m, 's' => self::sesion(), 't' => $t], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
        return '<link rel="icon" id="shkFav" href="' . e($t[$m]['f']) . "\">\n<script>window.SHK_TEMA=$d;" . <<<'JS'
(function(){var C=window.SHK_TEMA;C.actual=function(){return C.t[C.m]?C.m:C.g;};
C.guardar=function(m){var a=C.actual();document.cookie='shikata_tema='+C.s+'.'+m+';path=/;samesite=lax';C.m=m;return C.t[a].n!==C.t[m].n;};
C.pintar=function(m){var t=C.t[m]||C.t[C.g],r=document.documentElement,d=t.b;
r.setAttribute('data-bs-theme',d);r.setAttribute('data-theme','atalaya-'+(m.indexOf('glass')===0&&!t.p?'glass':t.p||m==='empresa'?m:d));r.setAttribute('data-menu',t.e);
var f=document.getElementById('shkFav');if(f&&f.getAttribute('href')!==t.f){var n=f.cloneNode();n.setAttribute('href',t.f);f.replaceWith(n);}};
C.pintar(C.actual());})();</script>
JS;
    }

    /** Hojas de estilo de los temas propios que se pueden escoger (en el acceso, solo la del global) */
    public static function hojas(bool $acceso = false): string
    {
        $h = '';
        foreach (self::permitidos() as $c => $t) if ($t[3] && (!$acceso || $c === self::global())) $h .= '<link rel="stylesheet" href="' . e(self::urlCss($c)) . "\">\n";
        return $h;
    }

    /** Texto del tema global (o el de fábrica si no lo cambió) */
    public static function texto(string $k, string $def = ''): string
    {
        $x = self::propios()[self::global()]['textos'][$k] ?? '';
        return $x !== '' ? $x : $def;
    }

    // ------------------------------------------------------------------ reportes
    public static function pie(): string { return trim(self::ajustes()['reporte_pie'] ?? '') ?: self::PIE; }

    /** Marca para bin/pdf_reporte.py y Xlsx, siempre del tema global */
    public static function reporte(): array
    {
        $g = self::global(); $t = self::propios()[$g] ?? null;
        $r = ['producto' => self::producto($g), 'logo' => BASE_PATH . '/public/assets/shikata-logo.png', 'pie' => self::pie()];
        if (!$t) return $r;
        $png = fn($i) => ($f = self::imagen($g, $i)) && !str_ends_with($f, '.ico') ? $f : null;
        return ['producto' => $r['producto'], 'logo' => $png('emblema') ?? $r['logo'], 'logo_portada' => $png('logo_claro'), 'fondo_portada' => $png('fondo_portada'), 'leyenda' => $t['textos']['leyenda'],
                'color' => self::rgb($t['colores']['primario']), 'oscuro' => self::rgb($t['colores']['menu']), 'pie' => $r['pie']];
    }
}
