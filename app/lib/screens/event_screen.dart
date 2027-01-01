import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../models.dart';

class EventScreen extends StatelessWidget {
  final Event event;
  const EventScreen({super.key, required this.event});

  Future<void> _napusti(BuildContext context) async {
    try {
      await ApiClient.instance.post('/events/${event.id}/leave');
      if (!context.mounted) return;
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (!context.mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    final mjesto = [event.prostorija, event.venueAdresa]
        .where((s) => s.isNotEmpty)
        .join(' · ');

    return Scaffold(
      appBar: AppBar(
        title: Text(event.naziv),
        actions: [
          TextButton(
            onPressed: () => _napusti(context),
            child: const Text('Napusti'),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: ListTile(
              leading: const Icon(Icons.place),
              title: Text(event.venueNaziv),
              subtitle: mjesto.isEmpty ? null : Text(mjesto),
            ),
          ),
          Card(
            child: ListTile(
              leading: const Icon(Icons.schedule),
              title: Text('${formatVrijeme(event.pocetak)} – ${formatVrijeme(event.kraj)}'),
            ),
          ),
          if (event.opis.isNotEmpty)
            Padding(
              padding: const EdgeInsets.all(16),
              child: Text(event.opis),
            ),
          const SizedBox(height: 24),
          Center(
            child: Text(
              'Lista prisutnih stiže u sljedećem koraku',
              style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant),
            ),
          ),
        ],
      ),
    );
  }
}