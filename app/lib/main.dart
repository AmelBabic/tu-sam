import 'package:flutter/material.dart';

import 'api/api_client.dart';
import 'screens/home_screen.dart';
import 'screens/login_screen.dart';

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
      debugShowCheckedModeBanner: false,
      theme: ThemeData(colorSchemeSeed: Colors.teal, useMaterial3: true),
      home: ApiClient.instance.prijavljen
          ? const HomeScreen()
          : const LoginScreen(),
    );
  }
}