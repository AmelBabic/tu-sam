import 'package:flutter/material.dart';

import '../api/api_client.dart';
import 'login_screen.dart';

class ProfileTab extends StatefulWidget {
  const ProfileTab({super.key});

  @override
  State<ProfileTab> createState() => _ProfileTabState();
}

class _ProfileTabState extends State<ProfileTab> {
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
        _naLogin();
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
    final tema = Theme.of(context);

    if (_greska != null) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(_greska!, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            FilledButton(onPressed: _ucitaj, child: const Text('Pokušaj ponovo')),
          ],
        ),
      );
    }
    if (_ja == null) {
      return const Center(child: CircularProgressIndicator());
    }

    final ime = '${_ja!['ime']}';
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        CircleAvatar(
          radius: 40,
          child: Text(
            ime.isEmpty ? '?' : ime[0].toUpperCase(),
            style: tema.textTheme.headlineMedium,
          ),
        ),
        const SizedBox(height: 12),
        Text(ime, textAlign: TextAlign.center, style: tema.textTheme.headlineSmall),
        Text('${_ja!['email']}', textAlign: TextAlign.center),
        const SizedBox(height: 24),
        _Polje(naslov: 'Interesi', vrijednost: _ja!['interesi'] as String?),
        _Polje(naslov: 'O meni', vrijednost: _ja!['bio'] as String?),
        const SizedBox(height: 24),
        OutlinedButton.icon(
          onPressed: _odjava,
          icon: const Icon(Icons.logout),
          label: const Text('Odjavi se'),
        ),
      ],
    );
  }
}

class _Polje extends StatelessWidget {
  final String naslov;
  final String? vrijednost;
  const _Polje({required this.naslov, this.vrijednost});

  @override
  Widget build(BuildContext context) {
    final prazno = vrijednost == null || vrijednost!.isEmpty;
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(naslov),
      subtitle: Text(prazno ? 'Nije uneseno' : vrijednost!),
    );
  }
}