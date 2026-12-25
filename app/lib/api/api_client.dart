import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../config.dart';

/// Greška koju vraća API (ili kad nema konekcije: status 0)
class ApiException implements Exception {
  final int status;
  final String poruka;
  final List<String> detalji;

  ApiException(this.status, this.poruka, [this.detalji = const []]);

  @override
  String toString() =>
      detalji.isEmpty ? poruka : '$poruka\n${detalji.join('\n')}';
}

class ApiClient {
  ApiClient._();
  static final ApiClient instance = ApiClient._();

  String? _token;
  bool get prijavljen => _token != null;

  Future<void> ucitajToken() async {
    final prefs = await SharedPreferences.getInstance();
    _token = prefs.getString('token');
  }

  Future<void> sacuvajToken(String? token) async {
    _token = token;
    final prefs = await SharedPreferences.getInstance();
    if (token == null) {
      await prefs.remove('token');
    } else {
      await prefs.setString('token', token);
    }
  }

  Map<String, String> get _headers => {
    'Content-Type': 'application/json',
    if (_token != null) 'Authorization': 'Bearer $_token',
  };

  Uri _uri(String putanja, [Map<String, String>? query]) =>
      Uri.parse('${Config.apiUrl}$putanja').replace(queryParameters: query);

  Future<dynamic> get(String putanja, [Map<String, String>? query]) =>
      _posalji(() => http.get(_uri(putanja, query), headers: _headers));

  Future<dynamic> post(String putanja, [Object? tijelo]) => _posalji(() =>
      http.post(_uri(putanja), headers: _headers, body: jsonEncode(tijelo ?? {})));

  Future<dynamic> put(String putanja, [Object? tijelo]) => _posalji(() =>
      http.put(_uri(putanja), headers: _headers, body: jsonEncode(tijelo ?? {})));

  Future<dynamic> delete(String putanja) =>
      _posalji(() => http.delete(_uri(putanja), headers: _headers));

  Future<dynamic> _posalji(Future<http.Response> Function() zahtjev) async {
    final http.Response odgovor;
    try {
      // Import lokacija može trajati do ~30 s ako Geoapify ne radi i prelazi se na Overpass
      odgovor = await zahtjev().timeout(const Duration(seconds: 45));
    } catch (_) {
      throw ApiException(0, 'Nema konekcije sa serverom');
    }

    final tijelo = odgovor.bodyBytes.isEmpty
        ? null
        : jsonDecode(utf8.decode(odgovor.bodyBytes));

    if (odgovor.statusCode >= 200 && odgovor.statusCode < 300) {
      return tijelo;
    }
    if (odgovor.statusCode == 401) {
      await sacuvajToken(null); // token ne važi, korisnik se mora ponovo prijaviti
    }

    final greska = tijelo is Map ? tijelo : const {};
    throw ApiException(
      odgovor.statusCode,
      greska['error']?.toString() ?? 'Greška (${odgovor.statusCode})',
      (greska['detalji'] as List?)?.map((e) => e.toString()).toList() ??
          const [],
    );
  }
}