import 'package:flutter/material.dart';
import '../core/glass_theme.dart';
import 'auth_controller.dart';

class LoginScreen extends StatefulWidget {
  final AuthController authController;

  const LoginScreen({
    super.key,
    required this.authController,
  });

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  late final TextEditingController _serverCtrl;
  bool _showServerField = false;

  @override
  void initState() {
    super.initState();
    _serverCtrl = TextEditingController(text: widget.authController.apiClient.baseUrl);
  }

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _serverCtrl.dispose();
    super.dispose();
  }

  Future<void> _submitLogin() async {
    if (_serverCtrl.text.trim().isNotEmpty) {
      widget.authController.apiClient.baseUrl = _serverCtrl.text.trim();
    }
    await widget.authController.login(
      email: _emailCtrl.text,
      password: _passwordCtrl.text,
    );
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.authController,
      builder: (context, _) {
        return LiquidGlassScaffold(
          body: SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(20),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 420),
                  child: GlassCard(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            Container(
                              width: 44,
                              height: 44,
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(14),
                                gradient: const LinearGradient(
                                  colors: [
                                    BmsGlassTheme.primaryBlue,
                                    BmsGlassTheme.primaryIndigo,
                                  ],
                                ),
                              ),
                              alignment: Alignment.center,
                              child: const Text(
                                'BM',
                                style: TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w800,
                                  fontSize: 16,
                                ),
                              ),
                            ),
                            const SizedBox(width: 12),
                            const Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    'Bengkel Management',
                                    style: TextStyle(
                                      fontSize: 18,
                                      fontWeight: FontWeight.w800,
                                      color: BmsGlassTheme.slate900,
                                    ),
                                  ),
                                  Text(
                                    'Aplikasi Mekanik, Pelanggan & Armada',
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: BmsGlassTheme.slate500,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 20),
                        if (widget.authController.errorMessage != null) ...[
                          Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: const Color(0xFFFFF1F2),
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(color: const Color(0xFFFECDD3)),
                            ),
                            child: Text(
                              widget.authController.errorMessage!,
                              style: const TextStyle(
                                color: Color(0xFFBE123C),
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                          const SizedBox(height: 14),
                        ],
                        TextField(
                          key: const Key('login_email_field'),
                          controller: _emailCtrl,
                          keyboardType: TextInputType.emailAddress,
                          decoration: const InputDecoration(
                            labelText: 'Email Akun Bengkel / Pelanggan',
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          key: const Key('login_password_field'),
                          controller: _passwordCtrl,
                          obscureText: true,
                          decoration: const InputDecoration(
                            labelText: 'Kata Sandi',
                          ),
                        ),
                        if (_showServerField) ...[
                          const SizedBox(height: 12),
                          TextField(
                            controller: _serverCtrl,
                            decoration: const InputDecoration(
                              labelText: 'URL API Server Bengkel',
                            ),
                          ),
                        ],
                        const SizedBox(height: 18),
                        FilledButton(
                          key: const Key('login_submit_button'),
                          onPressed: widget.authController.isSubmitting ? null : _submitLogin,
                          style: FilledButton.styleFrom(
                            backgroundColor: BmsGlassTheme.primaryBlue,
                            padding: const EdgeInsets.symmetric(vertical: 14),
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(16),
                            ),
                          ),
                          child: Text(
                            widget.authController.isSubmitting ? 'Memverifikasi...' : 'Masuk ke Ruang Kerja',
                            style: const TextStyle(fontWeight: FontWeight.w700),
                          ),
                        ),
                        const SizedBox(height: 8),
                        TextButton(
                          onPressed: () => setState(() => _showServerField = !_showServerField),
                          child: Text(
                            _showServerField ? 'Sembunyikan Pengaturan Server' : 'Atur Endpoint API Server',
                            style: const TextStyle(fontSize: 12),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}
