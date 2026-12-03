#!/usr/bin/env python3
"""Captura la pantalla completa con el portal de escritorio de GNOME.

Sirve en sesiones Wayland, donde `import -window root` no funciona.
Uso: captura_portal.py <fichero.png> [segundos_de_espera]
Mueve la imagen que guarda el portal al fichero indicado. Devuelve 0 si ha ido bien.
"""
import os
import shutil
import sys
from urllib.parse import unquote, urlparse
from gi.repository import Gio, GLib

if len(sys.argv) < 2:
    sys.exit('Uso: captura_portal.py <fichero.png> [segundos_de_espera]')
bus = Gio.bus_get_sync(Gio.BusType.SESSION)
loop = GLib.MainLoop()
result = {}
def on_resp(conn, sender, path, iface, signal, params):
    code, res = params.unpack()
    result['code'] = code; result['uri'] = res.get('uri')
    loop.quit()
token = 'cc' + str(GLib.random_int())
sender = bus.get_unique_name()[1:].replace('.', '_')
handle = f'/org/freedesktop/portal/desktop/request/{sender}/{token}'
bus.signal_subscribe('org.freedesktop.portal.Desktop', 'org.freedesktop.portal.Request', 'Response', handle, None, 0, on_resp)
bus.call_sync('org.freedesktop.portal.Desktop', '/org/freedesktop/portal/desktop', 'org.freedesktop.portal.Screenshot', 'Screenshot',
  GLib.Variant('(sa{sv})', ('', {'handle_token': GLib.Variant('s', token), 'interactive': GLib.Variant('b', False)})), None, 0, -1, None)
GLib.timeout_add_seconds(int(sys.argv[2]) if len(sys.argv) > 2 else 20, loop.quit)
loop.run()
if result.get('code') != 0 or not result.get('uri'):
    sys.exit(1)
shutil.move(unquote(urlparse(result['uri']).path), sys.argv[1])
sys.exit(0 if os.path.getsize(sys.argv[1]) > 0 else 1)
