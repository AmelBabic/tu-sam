import 'dart:async';

import 'package:geolocator/geolocator.dart';

class LokacijaException implements Exception {
  final String poruka;
  LokacijaException(this.poruka);

  @override
  String toString() => poruka;
}

/// Vraća trenutnu lokaciju ili baca LokacijaException s porukom za korisnika
Future<Position> trenutnaLokacija() async {
  if (!await Geolocator.isLocationServiceEnabled()) {
    throw LokacijaException('Lokacija je isključena na uređaju. Uključi je u postavkama.');
  }

  var dozvola = await Geolocator.checkPermission();
  if (dozvola == LocationPermission.denied) {
    dozvola = await Geolocator.requestPermission();
  }
  if (dozvola == LocationPermission.denied) {
    throw LokacijaException('Bez dozvole za lokaciju ne možemo naći evente u blizini.');
  }
  if (dozvola == LocationPermission.deniedForever) {
    throw LokacijaException(
        'Dozvola za lokaciju je trajno odbijena. Uključi je u postavkama aplikacije.');
  }

  try {
    return await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high),
    ).timeout(const Duration(seconds: 15));
  } on TimeoutException {
    throw LokacijaException('Nije moguće odrediti lokaciju. Pokušaj ponovo.');
  }
}