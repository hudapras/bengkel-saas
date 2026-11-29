import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Utilitas pemformatan nominal Rupiah & angka standar Indonesia (titik ribuan, koma desimal)
/// agar pengguna aplikasi mobile tidak pernah salah ketik kelebihan angka nol (0).
class IndonesianFormat {
  static String thousand(num value) {
    final isNegative = value < 0;
    final intVal = value.abs().round();
    final raw = intVal.toString();
    final buffer = StringBuffer();

    for (var i = 0; i < raw.length; i++) {
      final posFromEnd = raw.length - i;
      buffer.write(raw[i]);
      if (posFromEnd > 1 && posFromEnd % 3 == 1) {
        buffer.write('.');
      }
    }

    return isNegative ? '-${buffer.toString()}' : buffer.toString();
  }

  static String rupiah(num value) {
    return 'Rp ${thousand(value)}';
  }

  static String? magnitudeHint(num value) {
    final absVal = value.abs();
    if (absVal < 1000) return null;
    if (absVal >= 1000000000) {
      final v = (absVal / 1000000000).toStringAsFixed(2).replaceAll(RegExp(r'\.?0+$'), '').replaceAll('.', ',');
      return '$v M';
    }
    if (absVal >= 1000000) {
      final v = (absVal / 1000000).toStringAsFixed(2).replaceAll(RegExp(r'\.?0+$'), '').replaceAll('.', ',');
      return '$v jt';
    }
    final v = (absVal / 1000).toStringAsFixed(1).replaceAll(RegExp(r'\.?0+$'), '').replaceAll('.', ',');
    return '$v rb';
  }

  static double parseNumber(String input) {
    var cleaned = input.trim().replaceAll(RegExp(r'^Rp\.?\s*', caseSensitive: false), '');
    cleaned = cleaned.replaceAll(' ', '');
    if (cleaned.isEmpty) return 0;

    // Jika berformat ribuan Indonesia (mis. 150.000 atau 1.250.000,5)
    if (RegExp(r'^-?\d{1,3}(\.\d{3})+(,\d+)?$').hasMatch(cleaned)) {
      cleaned = cleaned.replaceAll('.', '').replaceAll(',', '.');
      return double.tryParse(cleaned) ?? 0;
    }

    // Jika memakai koma desimal Indonesia (mis. 1,5)
    if (RegExp(r'^-?\d+,\d+$').hasMatch(cleaned)) {
      cleaned = cleaned.replaceAll(',', '.');
      return double.tryParse(cleaned) ?? 0;
    }

    // Hapus titik ribuan umum jika semua digit bulat
    if (!cleaned.contains(',') && RegExp(r'^-?\d[\d.]*$').hasMatch(cleaned) && '.'.allMatches(cleaned).length > 1) {
      cleaned = cleaned.replaceAll('.', '');
    }

    return double.tryParse(cleaned) ?? 0;
  }
}

class IndonesianNumberInputFormatter extends TextInputFormatter {
  final bool allowDecimal;

  const IndonesianNumberInputFormatter({this.allowDecimal = false});

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final text = newValue.text;
    if (text.isEmpty) {
      return newValue;
    }

    if (!allowDecimal) {
      final digitsOnly = text.replaceAll(RegExp(r'\D'), '');
      if (digitsOnly.isEmpty) {
        return const TextEditingValue(text: '');
      }
      final parsed = int.tryParse(digitsOnly) ?? 0;
      final formatted = IndonesianFormat.thousand(parsed);
      return TextEditingValue(
        text: formatted,
        selection: TextSelection.collapsed(offset: formatted.length),
      );
    }

    // Mode desimal koma Indonesia (mis. 1.250,5)
    final normalized = text.replaceAll(RegExp(r'[^0-9,]'), '');
    final parts = normalized.split(',');
    final intDigits = parts.first.replaceAll(RegExp(r'\D'), '');
    final formattedInt = intDigits.isEmpty ? '0' : IndonesianFormat.thousand(int.tryParse(intDigits) ?? 0);

    final result = parts.length > 1
        ? '$formattedInt,${parts.sublist(1).join('').substring(0, parts.sublist(1).join('').length.clamp(0, 2))}'
        : formattedInt;

    return TextEditingValue(
      text: result,
      selection: TextSelection.collapsed(offset: result.length),
    );
  }
}

class IndonesianNumberField extends StatefulWidget {
  final TextEditingController controller;
  final String label;
  final bool isCurrency;
  final bool allowDecimal;
  final String? suffixText;

  const IndonesianNumberField({
    super.key,
    required this.controller,
    required this.label,
    this.isCurrency = false,
    this.allowDecimal = false,
    this.suffixText,
  });

  @override
  State<IndonesianNumberField> createState() => _IndonesianNumberFieldState();
}

class _IndonesianNumberFieldState extends State<IndonesianNumberField> {
  String? _hint;

  @override
  void initState() {
    super.initState();
    _recomputeHint();
    widget.controller.addListener(_recomputeHint);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_recomputeHint);
    super.dispose();
  }

  void _recomputeHint() {
    final val = IndonesianFormat.parseNumber(widget.controller.text);
    final nextHint = widget.isCurrency ? IndonesianFormat.magnitudeHint(val) : null;
    if (nextHint != _hint && mounted) {
      setState(() => _hint = nextHint);
    }
  }

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: widget.controller,
      keyboardType: TextInputType.numberWithOptions(decimal: widget.allowDecimal),
      inputFormatters: [
        IndonesianNumberInputFormatter(allowDecimal: widget.allowDecimal),
      ],
      decoration: InputDecoration(
        labelText: widget.label,
        prefixText: widget.isCurrency ? 'Rp ' : null,
        suffixText: _hint ?? widget.suffixText,
      ),
    );
  }
}
