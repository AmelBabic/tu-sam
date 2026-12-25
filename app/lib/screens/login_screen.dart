import 'package:flutter/material.dart';

import '../api/api_client.dart';
import 'home_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _ime = TextEditingController();
  final _email = TextEditingController();
  final _lozinka = TextEditingController();

  bool _registracija = false; // false = prijava, true = registracija
  bool _ucitava = false;
  String? _greska;

  @override
  void dispose() {
    _ime.dispose();
    _email.dispose();
    _lozinka.dispose();
    super.dispose();
  }

  Future<void> _posalji() async {
    if (_ucitava || !_formKey.currentState!.validate()) return;
    setState(() {
      _ucitava = true;
      _greska = null;
    });

    try {
      final odgovor = await ApiClient.instance.post(
        _registracija ? '/register' : '/login',
        {
          if (_registracija) 'ime': _ime.text.trim(),
          'email': _email.text.trim(),
          'lozinka': _lozinka.text,
        },
      );
      await ApiClient.instance.sacuvajToken(odgovor['token'] as String);
      if (!mounted) return;
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => const HomeScreen()),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _greska = e.toString();
        _ucitava = false;
      });
    }
  }

  void _promijeniMod() {
    setState(() {
      _registracija = !_registracija;
      _greska = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final tema = Theme.of(context);

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Icon(Icons.waving_hand, size: 64, color: tema.colorScheme.primary),
                  const SizedBox(height: 12),
                  Text(
                    'Tu sam',
                    textAlign: TextAlign.center,
                    style: tema.textTheme.headlineMedium,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Upoznaj ljude na seminaru',
                    textAlign: TextAlign.center,
                    style: tema.textTheme.bodyMedium,
                  ),
                  const SizedBox(height: 32),
                  if (_registracija) ...[
                    TextFormField(
                      controller: _ime,
                      decoration: const InputDecoration(
                        labelText: 'Ime',
                        prefixIcon: Icon(Icons.person),
                        border: OutlineInputBorder(),
                      ),
                      textCapitalization: TextCapitalization.words,
                      textInputAction: TextInputAction.next,
                      validator: (v) =>
                      (v == null || v.trim().isEmpty) ? 'Unesite ime' : null,
                    ),
                    const SizedBox(height: 16),
                  ],
                  TextFormField(
                    controller: _email,
                    decoration: const InputDecoration(
                      labelText: 'Email',
                      prefixIcon: Icon(Icons.email),
                      border: OutlineInputBorder(),
                    ),
                    keyboardType: TextInputType.emailAddress,
                    autocorrect: false,
                    textInputAction: TextInputAction.next,
                    validator: (v) {
                      final email = v?.trim() ?? '';
                      final ispravan =
                      RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(email);
                      return ispravan ? null : 'Unesite ispravan email';
                    },
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _lozinka,
                    obscureText: true,
                    decoration: const InputDecoration(
                      labelText: 'Lozinka',
                      prefixIcon: Icon(Icons.lock),
                      border: OutlineInputBorder(),
                    ),
                    textInputAction: TextInputAction.done,
                    onFieldSubmitted: (_) => _posalji(),
                    validator: (v) {
                      final lozinka = v ?? '';
                      if (_registracija && lozinka.length < 8) {
                        return 'Lozinka mora imati najmanje 8 znakova';
                      }
                      return lozinka.isEmpty ? 'Unesite lozinku' : null;
                    },
                  ),
                  if (_greska != null) ...[
                    const SizedBox(height: 16),
                    Text(
                      _greska!,
                      textAlign: TextAlign.center,
                      style: TextStyle(color: tema.colorScheme.error),
                    ),
                  ],
                  const SizedBox(height: 24),
                  FilledButton(
                    onPressed: _ucitava ? null : _posalji,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: _ucitava
                          ? const SizedBox(
                        height: 20,
                        width: 20,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                          : Text(_registracija ? 'Registruj se' : 'Prijavi se'),
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextButton(
                    onPressed: _ucitava ? null : _promijeniMod,
                    child: Text(
                      _registracija
                          ? 'Već imaš nalog? Prijavi se'
                          : 'Nemaš nalog? Registruj se',
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}