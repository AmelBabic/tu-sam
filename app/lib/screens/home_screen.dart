import 'package:flutter/material.dart';

import 'nearby_tab.dart';
import 'profile_tab.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int _tab = 0;

  static const _naslovi = ['U blizini', 'Moji eventi', 'Chatovi', 'Profil'];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_naslovi[_tab]),
        actions: [
          if (_tab == 0)
            IconButton(
              icon: const Icon(Icons.qr_code_scanner),
              tooltip: 'Skeniraj QR kod',
              onPressed: () => ScaffoldMessenger.of(context).showSnackBar(
                const SnackBar(content: Text('Skener stiže u sljedećem koraku')),
              ),
            ),
        ],
      ),
      // IndexedStack čuva stanje svakog taba kad se prebacuješ između njih
      body: IndexedStack(
        index: _tab,
        children: const [
          NearbyTab(),
          _Uskoro(tekst: 'Ovdje će biti eventi koje organizuješ'),
          _Uskoro(tekst: 'Ovdje će biti tvoje konekcije i poruke'),
          ProfileTab(),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: const [
          NavigationDestination(
            icon: Icon(Icons.near_me_outlined),
            selectedIcon: Icon(Icons.near_me),
            label: 'U blizini',
          ),
          NavigationDestination(
            icon: Icon(Icons.event_outlined),
            selectedIcon: Icon(Icons.event),
            label: 'Moji eventi',
          ),
          NavigationDestination(
            icon: Icon(Icons.chat_bubble_outline),
            selectedIcon: Icon(Icons.chat_bubble),
            label: 'Chatovi',
          ),
          NavigationDestination(
            icon: Icon(Icons.person_outline),
            selectedIcon: Icon(Icons.person),
            label: 'Profil',
          ),
        ],
      ),
    );
  }
}

class _Uskoro extends StatelessWidget {
  final String tekst;
  const _Uskoro({required this.tekst});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Text(
          tekst,
          textAlign: TextAlign.center,
          style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant),
        ),
      ),
    );
  }
}