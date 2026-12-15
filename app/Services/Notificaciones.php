<?php
namespace App\Services;

use App\Core\{Auth, Database as DB};

/**
 * Campanita de la barra superior: lo que pasó en la cuenta y vale la pena ver.
 *  - cambios sensibles de VMware/GCP (los mismos tipos que avisan las alertas; «se apagó» solo producción), agrupados por barrido y tipo
 *  - servidores que salieron de operación o volvieron, y el candado cuando detiene el cambio (Operacion)
 *  - corridas que fallaron
 *  - verificación de integridad con problemas (solo administradores)
 * «Sin leer» = posterior a la última vez que el usuario abrió la campanita (app_usuarios.notif_vistas_en).
 * «Limpiar» oculta lo anterior solo para ese usuario (app_usuarios.notif_limpias_en): a los demás les sigue saliendo.
 */
class Notificaciones
{
    private const DIAS = 7;

    public static function lista(int $cuenta, int $max = 15): array
    {
        $u = Auth::usuario(); if (!$u) return ['items' => [], 'sin_leer' => 0];
        $visto = (string) ($u['notif_vistas_en'] ?? '');
        $desde = max(date('Y-m-d H:i:s', strtotime('-' . self::DIAS . ' days')), (string) ($u['notif_limpias_en'] ?? ''));
        $items = [];

        // Cambios sensibles, agrupados por barrido + tipo + vCenter/proyecto
        $tipos = Alertas::DEFECTO;
        $ph = implode(',', array_fill(0, count($tipos), '?'));
        $filas = DB::all("SELECT 'VMware' origen, k.corrida_id, k.tipo, k.vm_nombre, k.fecha, COALESCE(v.datacenter, vc.nombre) donde,
                    v.vcenter_id, v.datacenter, v.cluster, vc.nombre vcenter_nombre, s.hostname, s.entorno, s.sitio, s.ambiente, s.ambiente_por, s.ambiente_en,
                    NULL g_id, NULL g_proyecto, NULL g_ambiente
                  FROM cambios_vmware k LEFT JOIN vm_vmware v ON v.id = k.vm_id LEFT JOIN vcenters vc ON vc.id = k.vcenter_id LEFT JOIN servidores s ON s.vm_id = k.vm_id
                  WHERE k.cuenta_id = ? AND k.fecha > ? AND k.tipo IN ($ph)
                UNION ALL
                SELECT 'GCP', k.corrida_id, k.tipo, k.vm_nombre, k.fecha, k.proyecto,
                    NULL, NULL, NULL, NULL, s.hostname, s.entorno, s.sitio, s.ambiente, s.ambiente_por, s.ambiente_en, g.id, g.proyecto, g.ambiente
                  FROM cambios_gcp k LEFT JOIN vm_gcp g ON g.id = k.vm_id LEFT JOIN servidores s ON s.id = g.servidor_id
                  WHERE k.cuenta_id = ? AND k.fecha > ? AND k.tipo IN ($ph)", [$cuenta, $desde, ...$tipos, $cuenta, $desde, ...$tipos]);
        $ctx = null; $grupos = [];
        foreach ($filas as $f) {
            if ($f['tipo'] === 'apagada') {
                $ctx ??= Ambientes::contexto($cuenta);
                $f['hostname'] = $f['hostname'] ?: $f['vm_nombre'];
                $f['sitio_ef'] = Plataforma::sitio($f['datacenter'], $f['sitio'], $f['g_id'] ? 'GCP' : 'VMware');
                if (!Ambientes::resolver($f, $ctx)['protegido']) continue;
            }
            $k = $f['corrida_id'] . '|' . $f['tipo'] . '|' . $f['donde'];
            $grupos[$k] ??= ['tipo' => $f['tipo'], 'donde' => $f['donde'], 'origen' => $f['origen'], 'fecha' => $f['fecha'], 'vms' => []];
            $grupos[$k]['vms'][] = $f['vm_nombre'];
        }
        foreach ($grupos as $g) {
            [$nom, $ico, $col] = Barrido::TIPOS[$g['tipo']] ?? [$g['tipo'], 'dot', 'secondary'];
            $n = count($g['vms']);
            $items[] = ['fecha' => $g['fecha'], 'icono' => $ico, 'color' => $col,
                'titulo' => $nom . ($n > 1 ? " ($n VMs)" : '') . ($g['tipo'] === 'apagada' ? ' · producción' : ''),
                'texto' => ($g['donde'] ? $g['donde'] . ': ' : '') . implode(', ', array_slice($g['vms'], 0, 3)) . ($n > 3 ? ' y ' . ($n - 3) . ' más' : ''),
                'url' => '/cambios?' . http_build_query(['periodo' => '7', 'tipo' => $g['tipo'], 'origen' => strtolower($g['origen']), 'q' => $n === 1 ? $g['vms'][0] : ''])];
        }

        // Servidores que salieron de operación o volvieron (también desarrollo), agrupados por barrido y estado
        $g = [];
        foreach (DB::all("SELECT * FROM operacion_eventos WHERE cuenta_id = ? AND fecha > ? AND corrida_id IS NOT NULL ORDER BY id DESC LIMIT 300", [$cuenta, $desde]) as $o) {
            $k = $o['corrida_id'] . '|' . $o['a'] . '|' . $o['prod'];
            $g[$k] ??= ['a' => $o['a'], 'prod' => (int) $o['prod'], 'fecha' => $o['fecha'], 'n' => []]; $g[$k]['n'][] = $o['hostname'];
        }
        foreach ($g as $x) {
            $n = count($x['n']); $vuelve = $x['a'] === 'activo';
            $items[] = ['fecha' => $x['fecha'], 'icono' => $vuelve ? 'lightning-charge-fill' : Operacion::ESTADOS[$x['a']][2], 'color' => $vuelve ? 'success' : ($x['prod'] ? 'danger' : 'warning'),
                'titulo' => ($vuelve ? 'Volvió a operación: hay que medirlo' : ($x['a'] === 'apagado' ? 'Salió de operación: apagado' : 'Por dar de baja')) . ($n > 1 ? " ($n)" : '') . ($x['prod'] ? ' · producción' : ''),
                'texto' => implode(', ', array_slice($x['n'], 0, 3)) . ($n > 3 ? ' y ' . ($n - 3) . ' más' : ''), 'url' => $vuelve ? '/servidores?q=' . rawurlencode($n === 1 ? $x['n'][0] : '') : '/servidores?vista=fuera'];
        }
        foreach (Operacion::retenidos($cuenta) as $x) if ((string) $x['desde'] > $desde)
            $items[] = ['fecha' => (string) $x['desde'], 'icono' => 'shield-lock-fill', 'color' => 'warning', 'titulo' => 'Cambio de estado detenido por el candado',
                'texto' => "{$x['nombre']}: {$x['n']} servidores saldrían de operación de un jalón", 'url' => '/servidores?vista=fuera'];

        // Corridas que fallaron
        foreach (DB::all("SELECT id, tipo, resumen, COALESCE(fin, inicio) fecha FROM corridas WHERE cuenta_id = ? AND estado = 'fallida' AND COALESCE(fin, inicio) > ? ORDER BY id DESC LIMIT 10", [$cuenta, $desde]) as $c)
            $items[] = ['fecha' => $c['fecha'], 'icono' => 'x-octagon', 'color' => 'danger', 'titulo' => 'Falló una corrida (#' . $c['id'] . ')',
                'texto' => mb_substr(error_humano($c['resumen']), 0, 110), 'url' => Programador::urlCorrida($c['tipo'], (int) $c['id'])];

        // Integridad (solo admin)
        if (Auth::puede('admin'))
            foreach (DB::all("SELECT fecha, detalle FROM app_bitacora WHERE evento = 'integridad_rota' AND fecha > ? ORDER BY id DESC LIMIT 3", [$desde]) as $b)
                $items[] = ['fecha' => $b['fecha'], 'icono' => 'shield-exclamation', 'color' => 'danger', 'titulo' => 'Registros alterados o borrados',
                    'texto' => mb_substr((string) $b['detalle'], 0, 110), 'url' => '/admin/integridad'];

        usort($items, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        foreach ($items as &$i) $i['nueva'] = $visto === '' || $i['fecha'] > $visto;
        unset($i);
        return ['items' => array_slice($items, 0, $max), 'sin_leer' => count(array_filter($items, fn($i) => $i['nueva']))];
    }

    public static function limpiar(): void
    {
        $n = date('Y-m-d H:i:s');
        if ($u = Auth::usuario()) DB::run('UPDATE app_usuarios SET notif_vistas_en = ?, notif_limpias_en = ? WHERE id = ?', [$n, $n, $u['id']]);
    }

    public static function marcarVistas(): void
    {
        if ($u = Auth::usuario()) DB::run('UPDATE app_usuarios SET notif_vistas_en = ? WHERE id = ?', [date('Y-m-d H:i:s'), $u['id']]);
    }
}
