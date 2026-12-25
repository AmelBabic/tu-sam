import 'package:flutter/material.dart';

import 'api/api_client.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await ApiClient.instance.ucitajToken();
  runApp(const TuSamApp());
}

class TuSamApp extends StatelessWidget {
  const TuSamApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Tu sam',
      theme: ThemeData(colorSchemeSeed: Colors.teal, useMaterial3: true),
      home: const HealthScreen(),
    );
  }
}

// Privremeni ekran: provjera da app vidi backend
class HealthScreen extends StatefulWidget {
  const HealthScreen({super.key});

  @override
  State<HealthScreen> createState() => _HealthScreenState();
}

class _HealthScreenState extends State<HealthScreen> {
  String _status = 'Provjeravam...';

  @override
  void initState() {
    super.initState();
    _provjeri();
  }

  Future<void> _provjeri() async {
    setState(() => _status = 'Provjeravam...');
    String rezultat;
    try {
      final odgovor = await ApiClient.instance.get('/health');
      rezultat = 'Server radi: ${odgovor['status']}';
    } on ApiException catch (e) {
      rezultat = e.toString();
    }
    if (!mounted) return; // ekran je možda zatvoren dok smo čekali odgovor
    setState(() => _status = rezultat);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tu sam')),
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(_status, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: _provjeri,
              child: const Text('Provjeri ponovo'),
            ),
          ],
        ),
      ),
    );
  }
}