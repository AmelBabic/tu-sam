import 'package:flutter/material.dart';

import '../api/api_client.dart';
import 'login_screen.dart';

// Privremeni početni ekran: u sljedećem koraku postaje ekran s tabovima
class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  Map<String, dynamic>? _ja;
  String? _greska;

  @override
  void initState() {
    super.initState();
    _ucitaj();
  }

  Future<void> _ucitaj() async {
    setState(() => _greska = null);
    try {
      final ja = await ApiClient.instance.get('/me');
      if (!mounted) return;
      setState(() => _ja = ja as Map<String, dynamic>);
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.status == 401) {
        _naLogin(); // token je istekao ili je neko drugi prijavljen
        return;
      }
      setState(() => _greska = e.toString());
    }
  }

  void _naLogin() {
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const LoginScreen()),
          (_) => false,
    );
  }

  Future<void> _odjava() async {
    await ApiClient.instance.sacuvajToken(null);
    if (!mounted) return;
    _naLogin();
  }

  @override
  Widget build(BuildContext context) {
    final Widget sadrzaj;
    if (_greska != null) {
      sadrzaj = Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(_greska!, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: _ucitaj, child: const Text('Pokušaj ponovo')),
        ],
      );
    } else if (_ja == null) {
      sadrzaj = const CircularProgressIndicator();
    } else {
      sadrzaj = Text(
        'Zdravo, ${_ja!['ime']}! 👋',
        style: Theme.of(context).textTheme.headlineSmall,
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('Tu sam'),
        actions: [
          IconButton(
            icon: const Icon(Icons.logout),
            tooltip: 'Odjava',
            onPressed: _odjava,
          ),
        ],
      ),
      body: Center(child: sadrzaj),
    );
  }
}