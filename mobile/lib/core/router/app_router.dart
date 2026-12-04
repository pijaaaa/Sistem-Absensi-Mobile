import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/providers/app_state_provider.dart';
import 'package:mobile/core/widgets/app_navigation_bar.dart';
import 'package:mobile/features/approval/presentation/screens/approval_screen.dart';
import 'package:mobile/features/attendance/presentation/screens/attendance_flow_screen.dart';
import 'package:mobile/features/attendance/presentation/screens/history_screen.dart';
import 'package:mobile/features/attendance/presentation/screens/offline_history_screen.dart';
import 'package:mobile/features/attendance/presentation/screens/team_attendance_monitoring_screen.dart';
import 'package:mobile/features/auth/presentation/screens/lock_screen.dart';
import 'package:mobile/features/auth/presentation/screens/login_screen.dart';
import 'package:mobile/features/auth/presentation/screens/device_registration_screen.dart';
import 'package:mobile/features/design_showcase/design_showcase_screen.dart';
import 'package:mobile/features/face/presentation/screens/enrollment_screen.dart';
import 'package:mobile/features/home/presentation/screens/all_activity_screen.dart';
import 'package:mobile/features/home/presentation/screens/home_screen.dart';
import 'package:mobile/features/leave/presentation/screens/all_leave_requests_screen.dart';
import 'package:mobile/features/leave/presentation/screens/leave_screen.dart';
import 'package:mobile/features/more/presentation/screens/more_screen.dart';
import 'package:mobile/features/notification/presentation/screens/notification_screen.dart';
import 'package:mobile/features/notification/presentation/screens/notification_preferences_screen.dart';
import 'package:mobile/features/onboarding/presentation/screens/onboarding_screen.dart';
import 'package:mobile/features/profile/presentation/screens/change_password_screen.dart';
import 'package:mobile/features/profile/presentation/screens/profile_screen.dart';
import 'package:mobile/features/attendance/presentation/screens/time_anchor_debug_screen.dart';
import 'package:mobile/features/attendance/presentation/screens/liveness_debug_screen.dart';
import 'package:mobile/splash_screen.dart';
import 'package:mobile/core/widgets/server_unreachable_banner.dart';

final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

final _homeNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'home');
final _historyNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'history');
final _leaveNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'leave');
final _approvalNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'approval');
final _profileNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'profile');
final _moreNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'more');

final routerProvider = Provider<GoRouter>((ref) {
  final refreshStream = _AppStateRefreshStream(ref);

  return GoRouter(
    navigatorKey: navigatorKey,
    initialLocation: '/splash',
    refreshListenable: refreshStream,
    redirect: (context, state) {
      final appState = refreshStream.currentState;
      final location = state.matchedLocation;

      // 1) Splash belum selesai → tetap di splash
      if (!appState.splashDone) {
        if (location != '/splash') return '/splash';
        return null;
      }

      // 2) Sudah login tapi terkunci sidik jari → layar kunci dulu
      if (appState.isLoggedIn && appState.locked) {
        return location == '/lock' ? null : '/lock';
      }

      // 3) Sudah login, tapi di splash/onboarding/login/lock → ke home
      if (appState.isLoggedIn) {
        if (location == '/lock') return '/home';
        if (location == '/splash' ||
            location == '/onboarding' ||
            location == '/login') {
          return '/home';
        }
        return null;
      }

      // 3) Belum login + belum onboarding → ke onboarding
      if (!appState.onboardingDone) {
        if (location != '/onboarding') return '/onboarding';
        return null;
      }

      // 4) Belum login + sudah onboarding → ke login (dari route manapun)
      if (location != '/login') return '/login';
      return null;
    },
    routes: [
      GoRoute(
        path: '/splash',
        builder: (context, state) => const SplashScreen(),
      ),
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      GoRoute(path: '/lock', builder: (context, state) => const LockScreen()),
      GoRoute(
        path: '/onboarding',
        builder: (context, state) => const OnboardingScreen(),
      ),
      GoRoute(
        path: '/device-registration',
        builder: (context, state) => const DeviceRegistrationScreen(),
      ),
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) {
          return _DoubleBackToExit(
            child: Scaffold(
              body: Column(
                children: [
                  Expanded(child: navigationShell),
                  const ServerUnreachableBanner(),
                ],
              ),
              bottomNavigationBar: AppNavigationBar(
                currentIndex: navigationShell.currentIndex,
                onDestinationSelected: (index) =>
                    navigationShell.goBranch(index),
              ),
            ),
          );
        },
        branches: [
          StatefulShellBranch(
            navigatorKey: _homeNavigatorKey,
            routes: [
              GoRoute(
                path: '/home',
                builder: (context, state) => const HomeScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            navigatorKey: _historyNavigatorKey,
            routes: [
              GoRoute(
                path: '/history',
                builder: (context, state) => const HistoryScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            navigatorKey: _leaveNavigatorKey,
            routes: [
              GoRoute(
                path: '/leave',
                builder: (context, state) => const LeaveScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            navigatorKey: _approvalNavigatorKey,
            routes: [
              GoRoute(
                path: '/approval',
                builder: (context, state) => const ApprovalScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            navigatorKey: _profileNavigatorKey,
            routes: [
              GoRoute(
                path: '/profile',
                builder: (context, state) => const ProfileScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            navigatorKey: _moreNavigatorKey,
            routes: [
              GoRoute(
                path: '/more',
                builder: (context, state) => const MoreScreen(),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: '/attendance-flow',
        builder: (context, state) {
          final isCheckIn = state.uri.queryParameters['isCheckIn'] == 'true';
          return AttendanceFlowScreen(isCheckIn: isCheckIn);
        },
      ),
      // Dulu halaman terpisah (hanya antrean); kini satu halaman gabungan.
      GoRoute(path: '/offline-queue', redirect: (_, _) => '/offline-history'),
      GoRoute(
        path: '/offline-history',
        builder: (context, state) => const OfflineHistoryScreen(),
      ),
      GoRoute(
        path: '/team-attendance-monitoring',
        builder: (context, state) => const TeamAttendanceMonitoringScreen(),
      ),
      GoRoute(
        path: '/notifications',
        builder: (context, state) => const NotificationScreen(),
      ),
      GoRoute(
        path: '/change-password',
        builder: (context, state) => ChangePasswordScreen(
          forced: state.uri.queryParameters['forced'] == '1',
        ),
      ),
      GoRoute(
        path: '/account',
        builder: (context, state) => const ProfileScreen(accountView: true),
      ),
      GoRoute(
        path: '/activity',
        builder: (context, state) => const AllActivityScreen(),
      ),
      GoRoute(
        path: '/leave-requests',
        builder: (context, state) => const AllLeaveRequestsScreen(),
      ),
      GoRoute(
        path: '/notification-preferences',
        builder: (context, state) => const NotificationPreferencesScreen(),
      ),
      GoRoute(
        path: '/enrollment',
        builder: (context, state) => const EnrollmentScreen(),
      ),
      GoRoute(
        path: '/design-showcase',
        builder: (context, state) => const DesignShowcaseScreen(),
      ),
      GoRoute(
        path: '/time-anchor-debug',
        builder: (context, state) => const TimeAnchorDebugScreen(),
      ),
      GoRoute(
        path: '/liveness-debug',
        builder: (context, state) => const LivenessDebugScreen(),
      ),
    ],
    errorBuilder: (context, state) =>
        Scaffold(body: Center(child: Text(state.error.toString()))),
  );
});

class _AppStateRefreshStream extends ChangeNotifier {
  final Ref ref;
  AppState _currentState = const AppState();

  _AppStateRefreshStream(this.ref) {
    _currentState = ref.read(appStateProvider);
    ref.listen(appStateProvider, (previous, next) {
      _currentState = next;
      notifyListeners();
    });
  }

  AppState get currentState => _currentState;
}

/// Di halaman utama (tab bawah), back pertama hanya menampilkan pesan;
/// back kedua dalam 2 detik baru menutup aplikasi. Halaman yang di-push di atas
/// tab tetap kembali seperti biasa karena Navigator-nya yang menangani back.
class _DoubleBackToExit extends StatefulWidget {
  final Widget child;

  const _DoubleBackToExit({required this.child});

  @override
  State<_DoubleBackToExit> createState() => _DoubleBackToExitState();
}

class _DoubleBackToExitState extends State<_DoubleBackToExit> {
  DateTime? _lastBack;

  void _onBack() {
    final now = DateTime.now();
    if (_lastBack != null &&
        now.difference(_lastBack!) < const Duration(seconds: 2)) {
      SystemNavigator.pop();
      return;
    }
    _lastBack = now;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(
          content: Text('Tekan kembali sekali lagi untuk keluar'),
          duration: Duration(seconds: 2),
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _onBack();
      },
      child: widget.child,
    );
  }
}
