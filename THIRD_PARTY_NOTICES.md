# Third-party notices

Shikata bundles the following components so it can run without internet access. Each keeps its own license; license files travel with the files in `public/vendor/` and `resources/`.

| Component | Version | License | Location |
|---|---|---|---|
| AdminLTE | 4.10.4 | MIT | `public/vendor/adminlte/` |
| Bootstrap | 5.3.9 | MIT | `public/vendor/bootstrap/` |
| Bootstrap Icons | 1.13.2 | MIT | `public/vendor/bootstrap-icons/` |
| DataTables (+ Bootstrap 5 styling) | 2.x | MIT | `public/vendor/datatables/` |
| jQuery | 3.7.x | MIT | `public/vendor/jquery/` |
| OverlayScrollbars | 2.x | MIT | `public/vendor/overlayscrollbars/` |
| Popper | 2.11.8 | MIT | `public/vendor/bootstrap/` |
| Inter (Fontsource) | 5.3.1 | SIL OFL 1.1 | `public/vendor/fuentes/` |
| JetBrains Mono (Fontsource) | 5.3.1 | SIL OFL 1.1 | `public/vendor/fuentes/` |
| Exo 2 (Fontsource) | 5.3.1 | SIL OFL 1.1 | `public/vendor/fuentes/` |
| DejaVu Sans | — | Bitstream Vera / public domain | `resources/fuentes_pdf/` |
| Liberation Sans, Liberation Mono | 2.1.5 | SIL OFL 1.1 | `resources/fuentes_pdf/` (license: `LICENSE-Liberation`) |
| Tux, the Linux penguin (New Tux by gg3po, based on the original by Larry Ewing, lewing@isc.tamu.edu, and The GIMP) | 0.4 | GPL-2.0-or-later | `public/assets/tux.png` |
| GTFOBins data (program list and functions only) | — | GPL-3.0 | embedded in `herramientas/sudo-auditor/sudo_shikata_auditor.py` |

Exact versions of the web libraries: `public/vendor/VERSIONES.json`.

Installed separately (not bundled), from PyPI or `vendor/wheels/`: ansible-core (GPL-3.0), fpdf2 (LGPL-3.0), PyYAML, Jinja2, cryptography, pywinrm (MIT), requests (Apache-2.0), requests-ntlm (ISC), pyspnego (MIT), PySocks (BSD) and their dependencies (see `requirements/`).

GTFOBins: © its authors, <https://github.com/GTFOBins/GTFOBins.github.io>. Only the list of programs and their function categories is used; exploitation examples are not copied.
