import 'package:flutter/material.dart';
import 'api/bms_api_client.dart';
import 'auth/auth_controller.dart';
import 'auth/login_screen.dart';
import 'core/glass_theme.dart';
import 'features/customer_fleet/customer_fleet_home_screen.dart';
import 'features/mechanic/mechanic_home_screen.dart';
import 'local_storage/key_value_store.dart';
import 'models/bms_models.dart';
import 'offline_queue/mechanic_offline_queue.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final store = SharedPrefsKeyValueStore();
  final apiClient = BmsApiClient();
  final authController = AuthController(apiClient: apiClient, store: store);
  final offlineQueue = MechanicOfflineQueue(apiClient: apiClient, store: store);

  await Future.wait([
    authController.restoreSession(),
    offlineQueue.loadFromDisk(),
  ]);

  runApp(
    BmsMobileApp(
      authController: authController,
      offlineQueue: offlineQueue,
    ),
  );
}

class BmsMobileApp extends StatelessWidget {
  final AuthController authController;
  final MechanicOfflineQueue offlineQueue;

  const BmsMobileApp({
    super.key,
    required this.authController,
    required this.offlineQueue,
  });

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Bengkel Management Mobile',
      debugShowCheckedModeBanner: false,
      theme: BmsGlassTheme.lightTheme(),
      home: ListenableBuilder(
        listenable: authController,
        builder: (context, _) {
          if (authController.isBootstrapping) {
            return const LiquidGlassScaffold(
              body: Center(child: CircularProgressIndicator()),
            );
          }

          if (!authController.isAuthenticated) {
            return LoginScreen(authController: authController);
          }

          final mode = authController.user!.workspaceMode;
          if (mode == WorkspaceMode.mechanic) {
            return MechanicHomeScreen(
              authController: authController,
              offlineQueue: offlineQueue,
            );
          }

          return CustomerFleetHomeScreen(authController: authController);
        },
      ),
    );
  }
}
