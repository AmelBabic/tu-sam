import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../api/api_client.dart';
import '../models.dart';
import 'event_screen.dart';

// QR kod eventa sadrži "tusam:" + qr_token, da prepoznamo naše kodove
const qrPrefiks = 'tusam:';

class ScanScreen extends StatefulWidget {
  const ScanScreen({super.key});

  @override
  State<ScanScreen> createState() => _ScanScreenState();
}

class _ScanScreenState extends State<ScanScreen> {
  final _kamera = MobileScannerController(
    formats: const [BarcodeFormat.qrCode],
    // isti kod se ne prijavljuje više puta dok je u kadru
    detectionSpeed: DetectionSpeed.noDuplicates,
  );
  bool _salje = false;

  @override
  void dispose() {
    _kamera.dispose();
    super.dispose();
  }

  void _poruka(String tekst) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(tekst)));
  }

  // Šta god da je pročitano (kamera ili slika), ovdje se pretvara u zahtjev za ulazak
  Future<void> _obradiQr(String? sadrzaj) async {
    if (sadrzaj == null || sadrzaj.isEmpty) return;
    if (!sadrzaj.startsWith(qrPrefiks)) {
      _poruka('Ovo nije QR kod Tu sam eventa');
      return;
    }
    await _udji({'qr_token': sadrzaj.substring(qrPrefiks.length)});
  }

  Future<void> _udji(Map<String, String> podaci) async {
    if (_salje) return;
    setState(() => _salje = true);
    try {
      final odgovor = await ApiClient.instance.post('/events/join', podaci);
      final event = Event.fromJson(odgovor['event'] as Map<String, dynamic>);
      if (!mounted) return;
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => EventScreen(event: event)),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      _poruka(e.toString());
      setState(() => _salje = false);
    }
  }

  Future<void> _izGalerije() async {
    final slika = await ImagePicker().pickImage(source: ImageSource.gallery);
    if (slika == null) return; // korisnik je odustao
    try {
      final rezultat = await _kamera.analyzeImage(slika.path);
      final sadrzaj = rezultat?.barcodes.firstOrNull?.rawValue;
      if (!mounted) return;
      if (sadrzaj == null) {
        _poruka('Na slici nije pronađen QR kod');
        return;
      }
      await _obradiQr(sadrzaj);
    } catch (_) {
      if (!mounted) return;
      _poruka('Sliku nije moguće pročitati');
    }
  }

  Future<void> _rucniUnos() async {
    final kod = await showDialog<String>(
      context: context,
      builder: (_) => const _KodDialog(),
    );
    if (kod == null || kod.trim().isEmpty) return;
    await _udji({'kod': kod.trim()});
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Skeniraj QR kod')),
      body: Column(
        children: [
          Expanded(
            child: Stack(
              alignment: Alignment.center,
              children: [
                MobileScanner(
                  controller: _kamera,
                  onDetect: (capture) =>
                      _obradiQr(capture.barcodes.firstOrNull?.rawValue),
                ),
                // okvir koji pokazuje gdje uperiti kameru
                Container(
                  width: 240,
                  height: 240,
                  decoration: BoxDecoration(
                    border: Border.all(color: Colors.white, width: 3),
                    borderRadius: BorderRadius.circular(16),
                  ),
                ),
                if (_salje)
                  const Positioned.fill(
                    child: ColoredBox(
                      color: Colors.black54,
                      child: Center(child: CircularProgressIndicator()),
                    ),
                  ),
              ],
            ),
          ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _salje ? null : _izGalerije,
                      icon: const Icon(Icons.photo_library),
                      label: const Text('Iz galerije'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _salje ? null : _rucniUnos,
                      icon: const Icon(Icons.keyboard),
                      label: const Text('Unesi kod'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _KodDialog extends StatefulWidget {
  const _KodDialog();

  @override
  State<_KodDialog> createState() => _KodDialogState();
}

class _KodDialogState extends State<_KodDialog> {
  final _kod = TextEditingController();

  @override
  void dispose() {
    _kod.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Unesi kod eventa'),
      content: TextField(
        controller: _kod,
        autofocus: true,
        textCapitalization: TextCapitalization.characters,
        decoration: const InputDecoration(hintText: 'npr. K7M-3QX'),
        onSubmitted: (v) => Navigator.of(context).pop(v),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Odustani'),
        ),
        FilledButton(
          onPressed: () => Navigator.of(context).pop(_kod.text),
          child: const Text('Uđi'),
        ),
      ],
    );
  }
}