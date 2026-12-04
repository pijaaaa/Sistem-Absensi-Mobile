import 'package:flutter/material.dart';
import 'package:mobile/features/leave/presentation/screens/leave_history_tab.dart';

/// Halaman "Lihat Semua" dari Pengajuan Saya: seluruh pengajuan dengan
/// filter status (memakai daftar yang sama dengan tab Riwayat).
class AllLeaveRequestsScreen extends StatelessWidget {
  const AllLeaveRequestsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Semua Pengajuan')),
      body: const HistoryTab(),
    );
  }
}
