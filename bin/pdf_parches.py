#!/usr/bin/env python3
"""Shikata · PDF del reporte de parches (fpdf2). Uso: pdf_parches.py entrada.json salida.pdf
La entrada la arma App\\Services\\ParchesReporte::datos(). La marca (empresa, color, cliente, pie) viene en los datos:
aquí no hay ninguna. Estados: ok | av | mal | na."""
import json
import os
import re
import sys

from fpdf import FPDF

BASE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FU = os.path.join(BASE, "resources", "fuentes_pdf")
TINTA, GRIS, TENUE, BORDE, CLARO = (41, 41, 43), (61, 60, 60), (110, 110, 110), (191, 191, 191), (242, 241, 238)
EST = {"ok": ((222, 242, 230), (18, 104, 58)), "av": ((255, 240, 204), (133, 84, 0)), "mal": ((253, 222, 220), (160, 28, 24)), "na": ((232, 232, 232), (70, 70, 70))}
M = 12.7


class Pdf(FPDF):
    def __init__(self, d):
        super().__init__(orientation="L", unit="mm", format="Letter")
        self.d, self.m = d, d["marca"]
        c = self.m.get("color", "#2563EB").lstrip("#")
        self.ac = tuple(int(c[i:i + 2], 16) for i in (0, 2, 4))
        for fam, st, arch in (("sans", "", "LiberationSans-Regular"), ("sans", "B", "LiberationSans-Bold"), ("mono", "", "LiberationMono-Regular"), ("mono", "B", "LiberationMono-Bold"), ("dv", "", "DejaVuSans")):
            self.add_font(fam, st, os.path.join(FU, arch + ".ttf"))
        self.set_fallback_fonts(["dv"])
        self.set_margins(M, 24, M)
        self.set_auto_page_break(True, margin=16)
        self.alias_nb_pages()
        self.W = self.w - 2 * M
        self.cab = None
        self.set_title(f"Reporte de parches {d['folio']}")
        self.set_author(self.m["empresa"])
        self.set_creator(self.m.get("producto", "Shikata"))

    # ---------------------------------------------------------------- marco
    def nombrar(self, text):
        """Nombre del producto del tema global (no toca rutas ni comandos)"""
        p = self.m.get("producto", "Shikata") if hasattr(self, "m") else "Shikata"
        if p != "Shikata" and "shikata" in str(text).lower():
            antes = p.split("Shikata")[0] if "Shikata" in p else ""
            text = re.sub(r"(?<![\w./-])" + (f"(?<!{re.escape(antes)})" if antes else "") + r"(?:Shikata|SHIKATA)(?![\w-]|\.\w)", lambda _: p, str(text))
        return text

    def normalize_text(self, text):
        return super().normalize_text(self.nombrar(text))

    def header(self):
        self.set_xy(M, 9)
        self.f("B", 15, self.ac)
        self.cell(80, 7, self.m["empresa"])
        self.f("", 8, GRIS)
        self.set_xy(M, 10.5)
        self.cell(self.W, 5, "  |  ".join(x for x in (self.m.get("area"), self.m.get("cliente")) if x), align="R")
        self.set_draw_color(*self.ac)
        self.set_line_width(0.4)
        self.line(M, 18, self.w - M, 18)
        self.set_line_width(0.2)
        self.set_y(24)

    def footer(self):
        self.set_y(-12)
        self.f("", 8, TENUE)
        self.cell(self.W / 2, 4, f"{self.m['empresa'].capitalize()}  ·  {self.m.get('pie', '')}")
        self.cell(self.W / 2, 4, f"Reporte de parches {self.d['folio']} — Página {self.page_no()} de {{nb}}", align="R")

    def f(self, st="", tam=10, col=TINTA, fam="sans"):
        self.set_font(fam, st, tam)
        self.set_text_color(*col)

    def cabe(self, alto):
        if self.get_y() + alto > self.h - 16:
            self.add_page()
            return False
        return True

    # ---------------------------------------------------------------- bloques
    def h1(self, t, junto=30):
        self.cabe(junto)
        self.ln(3)
        y = self.get_y()
        self.set_fill_color(*self.ac)
        self.rect(M, y, 1.6, 7, style="F")
        self.set_x(M + 4)
        self.f("B", 14)
        self.start_section(t, level=0)
        self.cell(0, 7, t, new_x="LMARGIN", new_y="NEXT")
        self.ln(2)

    def h2(self, t, junto=24, nivel=1):
        self.cabe(junto)
        self.ln(2)
        self.f("B", 11, self.ac)
        self.start_section(t, level=nivel)
        self.cell(0, 6, t, new_x="LMARGIN", new_y="NEXT")
        self.ln(0.5)

    def p(self, t, tam=10, col=TINTA):
        self.f("", tam, col)
        self.multi_cell(self.W, tam * 0.48, t, align="L", markdown=True, new_x="LMARGIN", new_y="NEXT")
        self.ln(1.5)

    def pares(self, filas, w1=48):
        for a, b in filas:
            self.f("", 9)
            n = len(self.multi_cell(self.W - w1 - 4, 4.4, str(b), dry_run=True, output="LINES"))
            alto = max(1, n) * 4.4 + 2.4
            self.cabe(alto)
            y = self.get_y()
            self.set_draw_color(*BORDE)
            self.set_fill_color(*CLARO)
            self.rect(M, y, w1, alto, style="DF")
            self.rect(M + w1, y, self.W - w1, alto)
            self.set_xy(M + 2, y + 1.2)
            self.f("B", 9)
            self.cell(w1 - 4, 4.4, str(a))
            self.set_xy(M + w1 + 2, y + 1.2)
            self.f("", 9)
            self.multi_cell(self.W - w1 - 4, 4.4, str(b), align="L")
            self.set_y(y + alto)
        self.ln(2)

    def pastilla(self, x, y, t, e, tam=7.5, ancho=None):
        fo, ti = EST.get(e, EST["na"])
        self.set_font("sans", "B", tam)
        while ancho and self.get_string_width(t) + 4 > ancho and tam > 5:
            tam -= 0.5
            self.set_font("sans", "B", tam)
        w = self.get_string_width(t) + 4
        self.set_fill_color(*fo)
        self.rect(x, y, w, 4.6, style="F", round_corners=True, corner_radius=1)
        self.set_text_color(*ti)
        self.set_xy(x, y)
        self.cell(w, 4.6, t, align="C")

    def enc(self, cols, an):
        self.set_fill_color(*TINTA)
        y = self.get_y()
        self.rect(M, y, sum(an), 6.4, style="F")
        x = M
        self.f("B", 8, (255, 255, 255))
        for c, w in zip(cols, an):
            self.set_xy(x + 1.5, y + 1)
            self.cell(w - 2, 4.4, c)
            x += w
        self.set_y(y + 6.4)

    def tabla(self, cols, pesos, filas, tam=8):
        """celda = texto o {"t", "e"} (pastilla). Filas largas se parten entre páginas repitiendo el encabezado."""
        an = [self.W * p / sum(pesos) for p in pesos]
        lh = tam * 0.46
        self.cabe(20)
        self.enc(cols, an)
        tope = int((self.h - 16 - 24 - 12) / lh)
        for fila in filas:
            cel = []
            for c, w in zip(fila, an):
                if isinstance(c, dict):
                    cel.append(c)
                    continue
                self.f("", tam)
                cel.append(self.multi_cell(w - 3, lh, str(c if c not in (None, "") else "—"), dry_run=True, output="LINES")[:tope] or ["—"])
            alto = max([len(c) * lh for c in cel if isinstance(c, list)] + [4.6]) + 2
            if self.get_y() + alto > self.h - 16:
                self.add_page()
                self.enc(cols, an)
            y, x = self.get_y(), M
            self.set_draw_color(*BORDE)
            for c, w in zip(cel, an):
                self.set_draw_color(*BORDE)
                self.rect(x, y, w, alto)
                if isinstance(c, dict):
                    self.pastilla(x + 1.5, y + (alto - 4.6) / 2 if alto < 9 else y + 1.2, c["t"], c.get("e"), ancho=w - 3)
                else:
                    self.f("", tam)
                    for i, l in enumerate(c):
                        self.set_xy(x + 1.5, y + 1 + i * lh)
                        self.cell(w - 3, lh, l)
                x += w
            self.set_y(y + alto)
        self.ln(3)

    def kpis(self, ks):
        an = (self.W - 3 * (len(ks) - 1)) / len(ks)
        y = self.get_y()
        for i, (t, v, e) in enumerate(ks):
            x = M + i * (an + 3)
            fo, ti = EST[e] if e != "na" else (CLARO, TINTA)
            self.set_fill_color(*fo)
            self.rect(x, y, an, 17, style="F", round_corners=True, corner_radius=1.5)
            self.set_xy(x + 3, y + 2)
            self.f("B", 17, ti)
            self.cell(an - 6, 8, str(v))
            self.set_xy(x + 3, y + 10.8)
            self.f("", 8, GRIS)
            self.cell(an - 6, 4, t)
        self.set_y(y + 21)

    # ---------------------------------------------------------------- terminales
    TAM, LH = 6.4, 2.75

    def renglones(self, blo, host, ancho):
        """[(tipo, texto)] ya partidos al ancho: c = prompt + comando, s = salida"""
        self.set_font("mono", "", self.TAM)
        n = int((ancho - 5) / self.get_string_width("0"))
        pr, r = f"[root@{host} ~]# ", []
        for b in blo:
            t = pr + b["cmd"]
            r.append(("c", t[:n]))
            r += [("k", t[i:i + n]) for i in range(n, len(t), n)]
            for l in b["l"] or []:
                l = l.expandtabs(8)
                r += [("s", l[i:i + n]) for i in range(0, max(1, len(l)), n)]
        r.append(("c", pr + "█"))
        return r

    def ventana(self, x, y, ancho, host, rot, ren, pr):
        alto = 6 + len(ren) * self.LH + 3
        self.set_draw_color(90, 90, 90)
        self.set_fill_color(230, 230, 230)
        self.rect(x, y, ancho, 5.4, style="DF")
        self.set_fill_color(12, 12, 12)
        self.rect(x, y + 5.4, ancho, alto - 5.4, style="DF")
        self.set_xy(x + 2, y + 0.7)
        self.f("", 7.5, (26, 26, 26))
        self.cell(ancho - 30, 4, f"root@{host}: ~ - PuTTY")
        # botones de la ventana
        self.set_draw_color(40, 40, 40)
        bx = x + ancho - 18
        self.line(bx, y + 3, bx + 2.2, y + 3)
        self.rect(bx + 6, y + 1.7, 2.2, 2.2)
        self.line(bx + 12, y + 1.7, bx + 14.2, y + 3.9)
        self.line(bx + 12, y + 3.9, bx + 14.2, y + 1.7)
        if rot:
            self.set_font("sans", "B", 7)
            w = self.get_string_width(rot) + 4
            self.set_fill_color(*self.ac)
            self.rect(bx - w - 4, y + 0.8, w, 3.8, style="F", round_corners=True, corner_radius=0.8)
            self.set_text_color(255, 255, 255)
            self.set_xy(bx - w - 4, y + 0.8)
            self.cell(w, 3.8, rot, align="C")
        yy = y + 7
        for t, l in ren:
            self.set_xy(x + 2, yy)
            if t == "c":
                self.f("B", self.TAM, (22, 198, 12), "mono")
                a = self.get_string_width(pr)
                self.cell(a, self.LH, l[:len(pr)])
                self.f("", self.TAM, (255, 255, 255), "mono")
                self.set_x(x + 2 + a)
                self.cell(0, self.LH, l[len(pr):])
            else:
                self.f("", self.TAM, (255, 255, 255) if t == "k" else (204, 204, 204), "mono")
                self.cell(0, self.LH, l)
            yy += self.LH
        return alto

    def trozos(self, r, maxi):
        return [r[i:i + maxi] for i in range(0, len(r), maxi)] or [[]]

    def terminal(self, blo, host):
        r, pr = self.renglones(blo, host, self.W), f"[root@{host} ~]# "
        while r:
            libres = int((self.h - 16 - self.get_y() - 10) / self.LH)
            if libres < min(12, len(r)):
                self.add_page()
                continue
            t, r = r[:libres], r[libres:]
            self.set_y(self.get_y() + self.ventana(M, self.get_y(), self.W, host, "", t, pr) + 3)

    def lado_a_lado(self, a, d, host, fa, fd):
        """Mismo comando a la misma altura en las dos ventanas"""
        an, pr = (self.W - 4) / 2, f"[root@{host} ~]# "
        por = {b["cmd"]: b for b in d}
        cmds = [b["cmd"] for b in a] + [b["cmd"] for b in d if b["cmd"] not in {x["cmd"] for x in a}]
        pa = {b["cmd"]: b for b in a}
        pag_a, pag_d = [], []

        def suelta():
            if pag_a:
                n = max(len(pag_a), len(pag_d))
                y = self.get_y()
                h = self.ventana(M, y, an, host, f"ANTES · {fa}" if fa else "ANTES", pag_a + [("s", "")] * (n - len(pag_a)), pr)
                self.ventana(M + an + 4, y, an, host, f"DESPUÉS · {fd}" if fd else "DESPUÉS", pag_d + [("s", "")] * (n - len(pag_d)), pr)
                self.set_y(y + h + 3)
                pag_a.clear()
                pag_d.clear()
        for c in cmds:
            ra = self.renglones([pa[c]], host, an)[:-1] if c in pa else []
            rd = self.renglones([por[c]], host, an)[:-1] if c in por else []
            n = max(len(ra), len(rd))
            ra += [("s", "")] * (n - len(ra))
            rd += [("s", "")] * (n - len(rd))
            while ra:
                libres = int((self.h - 16 - self.get_y() - 10) / self.LH) - len(pag_a)
                if libres < min(n, 14):
                    suelta()
                    self.add_page()
                    continue
                pag_a += ra[:libres]
                pag_d += rd[:libres]
                ra, rd = ra[libres:], rd[libres:]
        suelta()

    def paquetes(self, ps):
        """Dos columnas de tabla por página: cientos de paquetes en pocas hojas"""
        an, lh = (self.W - 4) / 2, 3.9
        cw = [an * 0.40, an * 0.30, an * 0.30]

        def corta(t, w, tam=6.8):
            self.set_font("sans", "", tam)
            t = str(t or "—")
            if self.get_string_width(t) <= w:
                return t
            while t and self.get_string_width(t + "…") > w:
                t = t[:-1]
            return t + "…"
        i = 0
        while i < len(ps):
            if self.h - 16 - self.get_y() < 30:
                self.add_page()
            y0 = self.get_y()
            caben = int((self.h - 16 - y0 - 6) / lh)
            resto = len(ps) - i
            por = caben if resto > 2 * caben else (resto + 1) // 2
            for col in range(2):
                x = M + col * (an + 4)
                tr = ps[i:i + por]
                i += len(tr)
                if not tr:
                    break
                self.set_fill_color(*TINTA)
                self.rect(x, y0, an, 5, style="F")
                self.f("B", 7, (255, 255, 255))
                xx = x
                for t, w in zip(("Paquete", "Antes", "Después"), cw):
                    self.set_xy(xx + 1, y0 + 0.5)
                    self.cell(w, 4, t)
                    xx += w
                for k, (n, a, d) in enumerate(tr):
                    y = y0 + 5 + k * lh
                    if k % 2:
                        self.set_fill_color(248, 247, 245)
                        self.rect(x, y, an, lh, style="F")
                    xx = x
                    for j, (t, w) in enumerate(zip((n, a or "(nuevo)", d or "(se quitó)"), cw)):
                        tt = corta(t, w - 2)
                        self.f("", 6.8, TENUE if t in ("(nuevo)", "(se quitó)") else TINTA)
                        self.set_xy(xx + 1, y)
                        self.cell(w - 2, lh, tt)
                        xx += w
                self.set_draw_color(*BORDE)
                self.rect(x, y0, an, 5 + len(tr) * lh)
            self.set_y(y0 + 5 + por * lh + 3)


def genera(d, salida):
    p = Pdf(d)
    p.add_page()
    n = len(d["servidores"])
    # ------------------------------------------------------------ portada compacta, como los reportes de servicio
    p.f("B", 9, p.ac)
    p.cell(0, 5, "REPORTE DE ACTUALIZACIÓN DE PARCHES  |  INFRAESTRUCTURA LINUX", new_x="LMARGIN", new_y="NEXT")
    if d.get("preliminar"):
        p.pastilla(M, p.get_y(), "PRELIMINAR: faltan pasos por terminar", "av", 9)
        p.ln(6)
    p.f("B", 18)
    p.multi_cell(p.W, 8, (f"{d['cambio']}: " if d.get("cambio") else "") + d["titulo"], align="L", new_x="LMARGIN", new_y="NEXT")
    p.f("", 9.5, GRIS)
    p.multi_cell(p.W, 5, "  ·  ".join(x for x in (f"Cliente: {d['marca']['cliente']}" if d["marca"].get("cliente") else "", f"Emitido: {d['generado']}", f"Por: {d['por']}" if d.get("por") else "", f"Folio: {d['folio']}") if x), align="L", new_x="LMARGIN", new_y="NEXT")
    p.ln(1)
    p.set_draw_color(*p.ac)
    p.set_line_width(0.5)
    p.line(M, p.get_y(), p.w - M, p.get_y())
    p.set_line_width(0.2)
    p.ln(4)
    p.kpis(d["kpis"])
    p.pares(d["datos"])

    p.h1("1. Resumen ejecutivo")
    k = {a: b for a, b, _ in d["kpis"]}
    dt, de = d["dictamen"]
    p.pastilla(M, p.get_y(), "Resultado: " + dt, de, 10)
    p.ln(7)
    t = f"La ventana incluyó **{n} servidor(es)** y cambió **{k['Paquetes cambiados']} paquete(s)** en total. **{k['Correctos']}** quedaron actualizados, reiniciados cuando hacía falta y con su configuración igual que antes."
    if k["Con diferencias"]:
        t += f" **{k['Con diferencias']}** quedaron actualizados pero con diferencias de configuración por revisar; se detallan en la sección de cada servidor."
    if k["Con error"]:
        t += f" **{k['Con error']}** tuvieron un error y necesitan atención."
    if k["Sin terminar"]:
        t += f" **{k['Sin terminar']}** no han terminado todos los pasos (instalación, reinicio pendiente o verificación)."
    p.p(t)
    p.p("La comparación se hace con dos fotos que Shikata toma en cada servidor: una antes de instalar y otra después. Cubre montajes, fstab, LVM, swap, red, rutas, DNS, puertos, servicios, usuarios, parámetros del kernel y los archivos de /etc.")

    p.h1("2. Servidores")
    p.tabla(["Servidor", "IP", "Sistema operativo", "Kernel", "Paq.", "Snapshot", "Instalación", "Reinicio", "Verificación"], [21, 16, 34, 36, 8, 18, 19, 17, 20],
            [[s["host"] + (" (PROD)" if s["prod"] else ""), s["ip"], cambio(s["so_antes"], s["so_despues"]), cambio(s["kernel_antes"], s["kernel_despues"]), s["npaq"]] + [{"t": e[0], "e": e[1]} for e in s["estados"][1:]] for s in d["servidores"]], 7.5)
    rev = [(s["host"], x) for s in d["servidores"] for x in s["revisar"]]
    if rev:
        p.h2("Diferencias por revisar")
        p.tabla(["Servidor", "Qué cambió"], [22, 130], rev, 8)

    p.h1("3. Línea de tiempo")
    p.tabla(["Fecha", "Servidor", "Acción", "Resultado", "Detalle", "Quién"], [17, 22, 20, 19, 80, 20], [[r[0], r[1], r[2], r[3], r[4], r[5]] for r in d["linea"]], 7.5)

    sev = {"Critical": ("Crítica", "mal"), "Important": ("Importante", "av"), "Moderate": ("Moderada", "na"), "Low": ("Baja", "na")}
    R = {"igual": ("Igual", "ok"), "cambio": ("Cambió (esperado)", "na"), "revisar": ("Revisar", "av")}
    for i, s in enumerate(d["servidores"], 1):
        p.add_page()
        p.h1(f"{i + 3}. {s['host']}")
        p.pares(s["datos"])
        if s.get("comprobaciones"):
            p.h2("Validación después del parche", 60)
            E = {"ok": "Correcto", "av": "Revisar", "mal": "Con error", "na": "Informativo"}
            p.tabla(["Comprobación", "Resultado", "Estado"], [40, 130, 20], [[c, t, {"t": E[e], "e": e}] for c, t, e in s["comprobaciones"]], 8.5)
        co = s.get("corregidos")
        if co and (co["avisos"] or co["cves"]):
            p.h2("Vulnerabilidades corregidas", 60)
            cu = {}
            for a in co["avisos"]:
                cu[a[1]] = cu.get(a[1], 0) + 1
            nom = {"Critical": "críticos", "Important": "importantes", "Moderate": "moderados", "Low": "bajos"}
            p.p(f"Esta actualización cerró **{len(co['avisos'])} avisos de seguridad** de Red Hat" + (" (" + ", ".join(f"{cu[k]} {nom[k]}" for k in nom if k in cu) + ")" if cu else "") + f", que juntan **{len(co['cves'])} CVE**. Son los avisos publicados entre la versión anterior y la nueva de cada paquete.", 9)
            p.tabla(["Aviso", "Severidad", "Paquetes"], [26, 20, 130], [[a, {"t": sev.get(b, (b, "na"))[0], "e": sev.get(b, (b, "na"))[1]}, ", ".join(c[:14]) + (f" … y {len(c) - 14} más" if len(c) > 14 else "")] for a, b, c in co["avisos"][:60]], 7.5)
            if len(co["avisos"]) > 60:
                p.p(f"Se muestran los 60 más graves de {len(co['avisos'])}.", 8.5, GRIS)
            for k in ("Critical", "Important"):
                l = [c for c, x in (co["cves"] or {}).items() if x == k]
                if l:
                    p.p(f"**CVE de los avisos {nom[k]} ({len(l)}):** " + ", ".join(l[:150]) + (f" … y {len(l) - 150} más" if len(l) > 150 else ""), 7.5)
        if s["config"]:
            p.h2("Configuración antes y después")
            p.tabla(["Configuración", "Antes", "Después", "Resultado", "Detalle (− ya no está, + nuevo, ~ cambió)"], [24, 30, 30, 20, 70],
                    [[c["nombre"], c["antes"], c["despues"], {"t": R[c["estado"]][0], "e": R[c["estado"]][1]}, "\n".join(c["detalle"]) or "Sin cambios"] for c in s["config"]], 7.5)
        else:
            p.p("No hay comparación de configuración: falta la foto de " + ("antes y la de después" if not s["antes"] and not s["despues"] else ("antes" if not s["antes"] else "después (se toma al reiniciar o con «Verificar»)")) + ".", 9, GRIS)
        if s["antes"] or s["despues"]:
            p.h2("Evidencias", 70)
            if s["antes"] and s["despues"]:
                p.lado_a_lado(s["antes"], s["despues"], s["host"], s.get("fecha_antes"), s.get("fecha_despues"))
            else:   # falta una de las dos: no se dibuja una terminal vacía
                p.p(f"**Antes** ({s['fecha_antes']}). La evidencia de después todavía no existe: se toma al reiniciar o con «Verificar»." if s["antes"] else f"**Después** ({s['fecha_despues']}). No hay evidencia de antes.", 9)
                p.terminal(s["antes"] or s["despues"], s["host"])
        if s.get("post"):
            p.h2(f"Evidencia posterior al parche · {s['fecha_despues']}", 60)
            p.terminal(s["post"], s["host"])
        if s.get("instalacion"):
            p.h2("Instalación (final de la salida)", 60)
            p.terminal([s["instalacion"]], s["host"])
        if s["paquetes"]:
            p.h2(f"Paquetes que cambiaron ({len(s['paquetes'])})", 40)
            p.paquetes(s["paquetes"])

    v = d["verificacion"]
    p.h1(f"{n + 4}. Autenticidad de este reporte", 80)
    p.p("Este documento se emitió, se firmó y se archivó automáticamente en Shikata. Para comprobar que es el original:")
    p.pares([("1. En Shikata", "Abre «Verificar documento» y sube este PDF. Shikata calcula su huella SHA-256 y revisa la firma: con un solo byte distinto deja de ser válido."),
             ("2. Por folio", f"En Parches → Reportes busca el folio {v['folio']} y compara la huella SHA-256 registrada con la de este archivo (sha256sum o Get-FileHash)."),
             ("3. Sin Shikata", "Con el archivo .firma.json que se descarga junto al reporte: php bin/shikata_pq.php verificar reporte.pdf reporte.pdf.firma.json")], 36)
    p.pares([("Folio", v["folio"]), ("Huella de los datos (SHA-256)", v["datos"]), ("Llave de firma", f"{v['llave']}  ({v['alg']})")], 56)
    nota = "La huella SHA-256 del archivo no puede ir impresa dentro del propio archivo (cambiaría al escribirla); está en Shikata, junto al folio."
    if d.get("omitidos"):
        nota += f" En las evidencias y los detalles se omitieron {d['omitidos']} renglón(es) con cuentas o equipos de administración."
    p.p(nota, 8.5, GRIS)
    p.output(salida)


def cambio(a, b):
    a, b = (str(x or "").replace("Red Hat Enterprise Linux", "RHEL").replace(" release", "").replace(" Server", "") for x in (a, b))
    return a if not b or a == b else f"{a or '?'}  →  {b}"


if __name__ == "__main__":
    with open(sys.argv[1], encoding="utf-8") as fh:
        genera(json.load(fh), sys.argv[2])
