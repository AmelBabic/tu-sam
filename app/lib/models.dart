// Pomoćne funkcije: MySQL vraća neke brojeve kao tekst (npr. "44.2029880")
double _dbl(dynamic v) => v is num ? v.toDouble() : double.parse(v.toString());
int _int(dynamic v) => v is int ? v : int.parse(v.toString());

String formatUdaljenost(int metara) => metara < 1000
    ? '$metara m'
    : '${(metara / 1000).toStringAsFixed(1).replaceAll('.', ',')} km';

String formatVrijeme(DateTime d) =>
    '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')}';

class Venue {
  final int id;
  final String naziv;
  final String opis; // hotel, university, theatre...
  final String adresa;
  final String grad;
  final double lat;
  final double lng;
  final int? udaljenostM; // samo kad dolazi iz pretrage u blizini

  const Venue({
    required this.id,
    required this.naziv,
    required this.opis,
    required this.adresa,
    required this.grad,
    required this.lat,
    required this.lng,
    this.udaljenostM,
  });

  factory Venue.fromJson(Map<String, dynamic> j) => Venue(
    id: _int(j['id']),
    naziv: j['naziv'] as String,
    opis: (j['opis'] ?? '') as String,
    adresa: (j['adresa'] ?? '') as String,
    grad: (j['grad'] ?? '') as String,
    lat: _dbl(j['lat']),
    lng: _dbl(j['lng']),
    udaljenostM: j['udaljenost_m'] == null ? null : _int(j['udaljenost_m']),
  );
}

class Event {
  final int id;
  final String naziv;
  final String opis;
  final String prostorija;
  final DateTime pocetak;
  final DateTime kraj;
  final int venueId;
  final String venueNaziv;
  final String venueAdresa;
  final String? qrToken; // vidi ga samo organizator
  final int? udaljenostM;

  const Event({
    required this.id,
    required this.naziv,
    required this.opis,
    required this.prostorija,
    required this.pocetak,
    required this.kraj,
    required this.venueId,
    required this.venueNaziv,
    required this.venueAdresa,
    this.qrToken,
    this.udaljenostM,
  });

  factory Event.fromJson(Map<String, dynamic> j) => Event(
    id: _int(j['id']),
    naziv: j['naziv'] as String,
    opis: (j['opis'] ?? '') as String,
    prostorija: (j['prostorija'] ?? '') as String,
    pocetak: DateTime.parse(j['pocetak'] as String),
    kraj: DateTime.parse(j['kraj'] as String),
    venueId: _int(j['venue_id']),
    venueNaziv: (j['venue_naziv'] ?? '') as String,
    venueAdresa: (j['venue_adresa'] ?? '') as String,
    qrToken: j['qr_token'] as String?,
    udaljenostM: j['udaljenost_m'] == null ? null : _int(j['udaljenost_m']),
  );
}