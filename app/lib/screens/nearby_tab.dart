import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';

import '../api/api_client.dart';
import '../models.dart';
import '../services/lokacija.dart';

const _radius = 1500; // metara

class NearbyTab extends StatefulWidget {
  const NearbyTab({super.key});

  @override
  State<NearbyTab> createState() => _NearbyTabState();
}

class _NearbyTabState extends State<NearbyTab> {
  List<Event> _eventi = [];
  List<Venue> _lokacije = [];
  Position? _pozicija;
  bool _ucitava = true;
  bool _osvjezava = false;
  String? _greska;

  @override
  void initState() {
    super.initState();
    _ucitaj();
  }

  // tiho = true kod povlačenja nadolje: lista ostaje vidljiva dok se osvježava
  Future<void> _ucitaj({bool tiho = false}) async {
    if (!tiho) {
      setState(() {
        _ucitava = true;
        _greska = null;
      });
    }
    try {
      final pozicija = await trenutnaLokacija();
      final query = {
        'lat': '${pozicija.latitude}',
        'lng': '${pozicija.longitude}',
        'radius': '$_radius',
      };
      // Oba zahtjeva šaljemo istovremeno
      final rezultati = await Future.wait([
        ApiClient.instance.get('/events/active', query),
        ApiClient.instance.get('/venues/nearby', query),
      ]);
      if (!mounted) return;
      setState(() {
        _pozicija = pozicija;
        _eventi = (rezultati[0] as List)
            .map((j) => Event.fromJson(j as Map<String, dynamic>))
            .toList();
        _lokacije = (rezultati[1] as List)
            .map((j) => Venue.fromJson(j as Map<String, dynamic>))
            .toList();
        _greska = null;
        _ucitava = false;
      });
    } on LokacijaException catch (e) {
      _prikaziGresku(e.toString());
    } on ApiException catch (e) {
      _prikaziGresku(e.toString());
    }
  }

  void _prikaziGresku(String poruka) {
    if (!mounted) return;
    setState(() {
      _greska = poruka;
      _ucitava = false;
    });
  }

  Future<void> _pronadjiNove() async {
    final pozicija = _pozicija;
    if (pozicija == null || _osvjezava) return;
    setState(() => _osvjezava = true);
    try {
      final odgovor = await ApiClient.instance.post('/venues/import', {
        'lat': pozicija.latitude,
        'lng': pozicija.longitude,
        'radius': _radius,
      });
      if (!mounted) return;
      final poruka = odgovor['izvor'] == 'baza'
          ? 'Vanjski servisi trenutno ne rade, prikazujem spremljene lokacije'
          : 'Novih lokacija: ${odgovor['novih']}';
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(poruka)));
      setState(() {
        _lokacije = (odgovor['venues'] as List)
            .map((j) => Venue.fromJson(j as Map<String, dynamic>))
            .toList();
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    } finally {
      if (mounted) setState(() => _osvjezava = false);
    }
  }

  IconData _ikonaZa(String opis) {
    switch (opis) {
      case 'hotel':
        return Icons.hotel;
      case 'university':
      case 'college':
        return Icons.school;
      case 'theatre':
      case 'arts_centre':
        return Icons.theater_comedy;
      default:
        return Icons.place;
    }
  }

  @override
  Widget build(BuildContext context) {
    final tema = Theme.of(context);

    if (_ucitava) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_greska != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.location_off, size: 48),
              const SizedBox(height: 12),
              Text(_greska!, textAlign: TextAlign.center),
              const SizedBox(height: 16),
              FilledButton(onPressed: _ucitaj, child: const Text('Pokušaj ponovo')),
            ],
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: () => _ucitaj(tiho: true),
      child: ListView(
        // da povlačenje radi i kad je lista kratka
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          Text('Upravo traje u blizini', style: tema.textTheme.titleMedium),
          const SizedBox(height: 8),
          if (_eventi.isEmpty)
            const _Prazno(tekst: 'Trenutno nema aktivnih eventa u blizini.'),
          ..._eventi.map(
                (e) => Card(
              child: ListTile(
                leading: const Icon(Icons.event),
                title: Text(e.naziv),
                subtitle: Text(
                  '${e.venueNaziv}${e.prostorija.isEmpty ? '' : ' · ${e.prostorija}'}\n'
                      'do ${formatVrijeme(e.kraj)}',
                ),
                isThreeLine: true,
                trailing: Text(formatUdaljenost(e.udaljenostM ?? 0)),
                onTap: () => ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Skeniraj QR kod u sali da uđeš na event')),
                ),
              ),
            ),
          ),
          const SizedBox(height: 24),
          Row(
            children: [
              Expanded(
                child: Text('Lokacije u blizini', style: tema.textTheme.titleMedium),
              ),
              TextButton.icon(
                onPressed: _osvjezava ? null : _pronadjiNove,
                icon: _osvjezava
                    ? const SizedBox(
                  width: 16,
                  height: 16,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
                    : const Icon(Icons.travel_explore),
                label: const Text('Pronađi nove'),
              ),
            ],
          ),
          const SizedBox(height: 8),
          if (_lokacije.isEmpty)
            const _Prazno(tekst: 'Nema spremljenih lokacija u blizini. Klikni „Pronađi nove“.'),
          ..._lokacije.map(
                (v) => Card(
              child: ListTile(
                leading: Icon(_ikonaZa(v.opis)),
                title: Text(v.naziv),
                subtitle: Text([v.adresa, v.grad].where((s) => s.isNotEmpty).join(', ')),
                trailing: Text(formatUdaljenost(v.udaljenostM ?? 0)),
              ),
            ),
          ),
          const SizedBox(height: 16),
          Text(
            'Powered by Geoapify · © OpenStreetMap contributors',
            textAlign: TextAlign.center,
            style: tema.textTheme.bodySmall,
          ),
        ],
      ),
    );
  }
}

class _Prazno extends StatelessWidget {
  final String tekst;
  const _Prazno({required this.tekst});

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Text(
          tekst,
          style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant),
        ),
      ),
    );
  }
}