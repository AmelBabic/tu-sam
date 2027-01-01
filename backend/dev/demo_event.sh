#!/bin/bash
# Pravi demo event koji traje upravo sad i ispisuje kod i QR za ulazak.
# Pokretanje iz root foldera repoa:  ./backend/dev/demo_event.sh [venue_id]
# (backend mora raditi; venue_id po defaultu 1)

API=${API_URL:-http://localhost:8000}
EMAIL=organizator@tusam.ba
LOZINKA=organizator123
VENUE=${1:-1}

# Izvuci polje iz JSON odgovora, npr.  echo "$odgovor" | polje token
polje() { php -r '$j = json_decode(stream_get_contents(STDIN), true); echo is_array($j) ? ($j[$argv[1]] ?? "") : "";' "$1"; }

# Prijava organizatora, a ako nalog još ne postoji, registracija
TOKEN=$(curl -s -X POST "$API/login" -H "Content-Type: application/json" \
  -d "{\"email\":\"$EMAIL\",\"lozinka\":\"$LOZINKA\"}" | polje token)
if [ -z "$TOKEN" ]; then
  TOKEN=$(curl -s -X POST "$API/register" -H "Content-Type: application/json" \
    -d "{\"ime\":\"Organizator\",\"email\":\"$EMAIL\",\"lozinka\":\"$LOZINKA\"}" | polje token)
fi
if [ -z "$TOKEN" ]; then
  echo "Ne mogu se prijaviti. Radi li backend na $API?"
  exit 1
fi

# Event počinje prije 10 minuta i traje 8 sati (vrijeme računara = vrijeme baze)
POCETAK=$(date -d '-10 min' '+%Y-%m-%d %H:%M:%S')
KRAJ=$(date -d '+8 hour' '+%Y-%m-%d %H:%M:%S')

ODGOVOR=$(curl -s -X POST "$API/events" -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"naziv\":\"Demo seminar\",\"opis\":\"Testni event za Tu sam\",\"venue_id\":$VENUE,\"prostorija\":\"Sala 1\",\"pocetak\":\"$POCETAK\",\"kraj\":\"$KRAJ\"}")

KOD=$(echo "$ODGOVOR" | polje kod)
QR=$(echo "$ODGOVOR" | polje qr_token)
if [ -z "$KOD" ]; then
  echo "Event nije napravljen: $ODGOVOR"
  exit 1
fi

echo "Demo seminar @ $(echo "$ODGOVOR" | polje venue_naziv), traje do $KRAJ"
echo
echo "  Kod za ručni unos:  $KOD"
echo "  Sadržaj QR koda:    tusam:$QR"
echo

if command -v qrencode >/dev/null; then
  qrencode -s 10 -o qr-demo.png "tusam:$QR"
  echo "QR slika spremljena u qr-demo.png (prevuci je na emulator ili otvori na telefonu)"
else
  echo "Za QR sliku instaliraj qrencode:  sudo apt install qrencode"
fi
