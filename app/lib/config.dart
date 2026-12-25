class Config {
  // Emulator: 10.0.2.2 je "localhost" tvog računara.
  // Pravi telefon: pokreni s --dart-define=API_URL=http://192.168.x.x:8000
  static const apiUrl = String.fromEnvironment(
    'API_URL',
    defaultValue: 'http://10.0.2.2:8000',
  );
}