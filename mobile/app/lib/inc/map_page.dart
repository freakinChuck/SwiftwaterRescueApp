// Native Einsatz-App eines Kontos (Gegenstück zu web/index.html, ohne WebView): Karte im Vollbild (flutter_map, drehbar),
// Einsatzkräfte, Externe, Rettlinge, PLS, Suchgebiet, Markierungen und Bereiche, feste Standorte, Nachrichten-Markierungen,
// Helikopter, eigener Standort; Kartenknöpfe rechts unten, Fenster «Ansicht», Seitenfenster und ☰-Menü (menu.dart).
// Alarme crit/high als Vollbild mit Quittieren, Hinweise als Snackbar. Punktwahl und Bereich zeichnen für die Fenster (MapCtl).
import 'dart:async';
import 'dart:io';
import 'dart:math' as math;

import 'package:flutter/material.dart' hide Text;
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../accounts.dart';
import '../demo.dart';
import '../demo_ui.dart';
import '../home.dart' show LoginPage, snack;
import '../monitor.dart';
import '../push.dart';
import '../service.dart';
import '../sys.dart';
import 'cc.dart';
import 'ctx.dart';
import 'geo.dart';
import 'docs.dart';
import 'flow.dart';
import 'hydro.dart';
import 'menu.dart';
import 'msgs.dart';
import 'people.dart';
import 'pois.dart';
import 'prefs.dart';
import 'rd.dart';
import 'res.dart';
import 'sos.dart';
import 'store.dart';
import 'util.dart';
import 'veh.dart';
import 'voice.dart';
import 'wtime.dart';
import '../i18n.dart';

const _fitPad = EdgeInsets.fromLTRB(50, 90, 80, 50);
const _homeWaitMs = 20000, _areaWaitMs = 30000;
// Quellen von Kartenereignissen, die von der Person ausgehen (nicht von der App selbst)
const _handSrc = {
  MapEventSource.dragStart,
  MapEventSource.onDrag,
  MapEventSource.multiFingerGestureStart,
  MapEventSource.onMultiFinger,
  MapEventSource.doubleTap,
  MapEventSource.doubleTapHold,
  MapEventSource.doubleTapZoomAnimationController,
  MapEventSource.flingAnimationController,
  MapEventSource.scrollWheel,
  MapEventSource.cursorKeyboardRotation,
  MapEventSource.keyboard,
};

class IncPage extends StatefulWidget {
  const IncPage({super.key, required this.account});
  final Account account;

  /// Konto, dessen Einsatz-App gerade offen ist (openAccount öffnet nicht doppelt)
  static String? openId;

  /// Konto, dessen Einsatz-App nach dem Antippen einer Meldung das Einsatzgebiet zeigen soll (openAccount mit focus)
  static final focusReq = ValueNotifier<String?>(null);

  @override
  State<IncPage> createState() => _IncPageState();
}

class _IncPageState extends State<IncPage> implements MapCtl {
  late final IncStore s = IncStore(widget.account);
  final mc = MapController();
  late final geo = GeoLayer(s); // Geodaten-Ebene (Issue #182)
  void _geoSync() {
    if (_mapReady) geo.sync(mc.camera, () => mounted ? setState(() {}) : null);
  }
  final rd = RdState();
  final _sk = GlobalKey<ScaffoldState>();
  StreamSubscription<Toast>? _tSub;
  StreamSubscription<String>? _eSub;
  bool _mapReady = false, _closing = false, _fold = false, _camOpen = false, _noteOpen = false;
  String? _panel;
  int? _follow, _fitted;
  String? _jfollow; // Folgen einer Einsatzkraft einer Partnerorganisation (Schlüssel jk, Issue #60)
  List<String>? _pinfo; // Personeninfo (Issue #105): 'u<user_id>' bzw. 'x<id der Externen>'
  int? _areaFocus; // seit wann das Einsatzgebiet gezeigt werden soll (focusArea)
  String _areaKey = ''; // zuletzt gezeigtes Ziel von focusArea
  double _rot = 0;

  // Punktwahl und Bereich zeichnen
  String? _pickHint;
  Completer<LatLng?>? _pick;
  Completer<List<LatLng>?>? _draw;
  final _drawPts = <LatLng>[];
  Color _drawCol = accOrange;
  bool _drawLine = false; // Linie (Issue #150): mindestens 2 Punkte, nicht geschlossen

  // Startansicht ohne Einsatz (homeView)
  bool _homeDone = false, _homeBusy = false;
  int _homeAt = 0;
  bool _autoBusy = false;
  String _autoKey = '';

  // Helikopter
  J? _air;
  bool _airBusy = false;
  int _airLast = 0;

  @override
  void initState() {
    super.initState();
    IncPage.openId = widget.account.id;
    _homeAt = DateTime.now().millisecondsSinceEpoch;
    _tSub = s.toasts.stream.listen((t) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).hideCurrentSnackBar();
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          backgroundColor: t.kind == 'err' ? accRed : (t.kind == 'ok' ? const Color(0xFF1E7A4C) : null),
          content: Text(t.title == null ? t.text : '${t.title}\n${t.text}'),
          duration: Duration(seconds: t.kind == 'err' ? 6 : 4)));
    });
    _eSub = s.events.stream.listen((e) {
      if (e == 'inc') _fitted = null;
      // neuer Notruf (Issue #240): Kamera auf die Person, Folgen und Auto-Übersicht enden
      final sid = e.startsWith('sos:') ? int.tryParse(e.substring(4)) : null, sp = sid == null ? null : sosById(s, sid);
      if (sp != null && sosPos(sp) != null && _mapReady) {
        _stopFollow();
        centerOn(sosPos(sp)!, zoom: math.max(16, mc.camera.zoom));
      }
    });
    s.addListener(_onStore);
    s.vx.addListener(_onVx); // Funk (Issue #113): Sprechtaste, Leiste, Zähler
    IncPage.focusReq.addListener(_onFocusReq);
    _onFocusReq();
    s.start();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _askLocation();
      // Demo-Modus (Issue #74): Erklärung beim ersten Öffnen
      if (s.demo && !Demo.i.welcomed && mounted) {
        Demo.i.welcomed = true;
        demoPanel(context, _demoChanged, first: true);
      }
    });
  }

  @override
  void dispose() {
    if (IncPage.openId == widget.account.id) IncPage.openId = null;
    IncPage.focusReq.removeListener(_onFocusReq);
    s.removeListener(_onStore);
    s.vx.removeListener(_onVx);
    _tSub?.cancel();
    _eSub?.cancel();
    s.dispose();
    rd.dispose();
    super.dispose();
  }

  /// Standort gleich beim Öffnen erlauben lassen; danach einmalig um «Immer zulassen» bitten (Teilen bei gesperrtem Bildschirm, track.dart).
  Future<void> _askLocation() async {
    if (await requestLocation() != locInUse || !mounted || s.demo) return; // Demo: kein Teilen im Hintergrund
    if (await prefs.getBool('bgAsked') == true || !mounted) return;
    await prefs.setBool('bgAsked', true);
    if (!mounted) return;
    final go = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
              title: const Text('Standort «Immer zulassen»?'),
              content: Text('Damit die Einsatzleitung deinen Standort im Einsatz auch bei gesperrtem Bildschirm oder geschlossener App sieht, '
                  'braucht die App den Standort «Immer». Geteilt wird nur, solange du an einem Einsatz teilnimmst und deine Einrückoption den Standort teilt.\n\n'
                  '${Platform.isAndroid ? 'Wähle auf der nächsten Seite «Immer zulassen».' : 'Wähle «Immer erlauben» bzw. in den Einstellungen «Immer».'} Ändern kannst du es jederzeit in den Einstellungen der App.'),
              actions: [
                TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Später')),
                FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Weiter')),
              ],
            ));
    if (go == true) {
      await requestBackgroundLocation();
      await syncService();
    }
  }

  /// Demo-Modus: Leitungsrechte umgeschaltet, Rechte und Stand neu laden
  void _demoChanged() {
    s.reloadMe().then((_) => s.poll());
  }

  // ---------- Abmelden ----------
  Future<void> _logout({required bool byServer}) async {
    if (_closing) return;
    _closing = true;
    final a = widget.account;
    if (s.demo) { // Demo-Modus: «Abmelden» beendet das Demo, kein Konto
      Navigator.of(context).popUntil((r) => r.isFirst);
      return;
    }
    await pushForget(a);
    if (!byServer) await a.api.logout();
    await Accounts.update(a.id, (x) => x.loggedOut = true);
    await syncService();
    if (!mounted) return;
    final nav = Navigator.of(context);
    nav.popUntil((r) => r.isFirst);
    if (byServer) {
      nav.push(MaterialPageRoute(builder: (_) => LoginPage(relogin: a)));
      snack(nav.context, 'Bei ${a.label} abgemeldet. Bitte neu anmelden.');
    }
  }

  // ---------- Reaktion auf neuen Stand ----------
  void _onVx() {
    if (mounted) setState(() {});
  }

  void _onStore() {
    if (!mounted) return;
    if (s.unauth) {
      _logout(byServer: true);
      return;
    }
    if (_follow != null) {
      final p = _partOf(_follow!);
      if (p == null) {
        _follow = null;
      } else if (_mapReady) {
        mc.move(llOf(p)!, mc.camera.zoom);
      }
    }
    if (_jfollow != null) {
      final p = jointPerson(s, _jfollow!);
      if (p == null || llOf(p) == null) {
        _jfollow = null;
      } else if (_mapReady) {
        mc.move(llOf(p)!, mc.camera.zoom);
      }
    }
    if (_mapReady) {
      final i = s.inc;
      if (_areaFocus != null) _focusNow();
      if (i != null && _fitted != ji(i['id'])) _startView(i);
      if (i == null) _homeView();
      if (s.autoView) _autoFit();
      _airPoll();
      _geoSync();
    }
    setState(() {});
  }

  J? _partOf(int uid) =>
      s.participants.where((p) => ji(p['user_id']) == uid && p['lat'] != null && p['left_at'] == null && p['mode'] != 'declined').firstOrNull;

  List<J> get _actParts => s.participants.where((p) => p['lat'] != null && p['left_at'] == null && p['mode'] != 'declined').toList();
  List<J> get _exts => s.externals.where((x) => x['lat'] != null && x['removed'] != 1 && x['removed'] != true).toList();

  // Startansicht beim Öffnen des Einsatzes: alle aktiven Positionen (startView)
  void _startView(J i) {
    if (s.autoView) {
      _fitted = ji(i['id']);
      return;
    }
    final pts = <LatLng>[
      ..._actParts.map((p) => llOf(p)!),
      ..._exts.map((p) => llOf(p)!),
      ...s.rescuees.where((r) => r['lat'] != null && r['rescued_at'] == null).map((r) => llOf(r)!),
      ...s.plsList().where((p) => p.on).map((p) => LatLng(p.lat, p.lon)),
    ];
    if (pts.isEmpty) {
      final p = s.plsList().firstOrNull;
      if (p == null) return;
      pts.add(LatLng(p.lat, p.lon));
    }
    _fitted = ji(i['id']);
    _homeDone = true;
    _fitRaw(pts);
  }

  // Startansicht ohne Einsatz: eigener Standort und eingeblendete feste Standorte (homeView)
  void _homeView() {
    if (_homeDone) return;
    final me = s.selfAt;
    final pl = s.vis('place') ? s.places.where((p) => placeShown(s, p)).expand((p) => placePts(p)).toList() : <LatLng>[];
    final pts = [?me, ...pl];
    if (pts.isEmpty) return;
    _homeBusy = true;
    _fitRaw(pts);
    _homeBusy = false;
    if (me != null || DateTime.now().millisecondsSinceEpoch - _homeAt > _homeWaitMs) _homeDone = true;
  }

  List<LatLng> _overviewPts() => [
        if (s.vis('app')) ..._actParts.map((p) => llOf(p)!),
        if (s.vis('ext')) ..._exts.map((p) => llOf(p)!),
        if (s.vis('res')) ...s.rescuees.where((r) => r['lat'] != null && r['rescued_at'] == null).map((r) => llOf(r)!),
        if (s.vis('pls')) ...s.plsList().where((p) => p.on).map((p) => LatLng(p.lat, p.lon)),
      ];

  void _autoFit() {
    final pts = _overviewPts();
    final k = pts.map((p) => '${p.latitude.toStringAsFixed(5)},${p.longitude.toStringAsFixed(5)}').join(';');
    if (k == _autoKey || pts.isEmpty) return;
    _autoKey = k;
    _autoBusy = true;
    _fitRaw(pts);
    _autoBusy = false;
  }

  /// Karte hat eine echte Grösse. Nach dem Antippen einer Meldung (App kalt gestartet bzw. aus dem Hintergrund geholt) meldet
  /// flutter_map onMapReady, bevor das System die Grösse des Bildschirms liefert (0 × 0 bzw. kImpossibleSize). Ein fitCamera gegen
  /// diese Grösse ergibt Zoom 0 bzw. NaN, die Karte blieb grau ohne Kacheln.
  bool get _camOk {
    final z = mc.camera.nonRotatedSize;
    return z.width > 0 && z.height > 0 && z.width.isFinite && z.height.isFinite;
  }

  List<LatLng>? _fitLater; // Ausschnitt, der auf die Grösse der Karte wartet

  void _fitRaw(List<LatLng> pts) {
    if (!_mapReady || pts.isEmpty) return;
    if (!_camOk) {
      _fitLater = pts; // nachgeholt bei MapEventNonRotatedSizeChange
      return;
    }
    _fitLater = null;
    if (pts.length == 1 || pts.every((p) => geoDist(p, pts.first) < 20)) {
      mc.move(pts.first, 15);
    } else {
      mc.fitCamera(CameraFit.coordinates(coordinates: pts, padding: _fitPad, maxZoom: 17));
    }
    final c = mc.camera; // Rückfall, falls die Anpassung trotzdem keinen gültigen Ausschnitt ergab
    if (!c.zoom.isFinite || !c.center.latitude.isFinite || !c.center.longitude.isFinite) mc.move(pts.first, 13);
  }

  void _stopFollow() {
    if (_follow != null || _jfollow != null || s.autoView) {
      _follow = null;
      _jfollow = null;
      if (s.autoView) s.setAuto(false);
      setState(() {});
    }
  }

  // ---------- MapCtl ----------
  @override
  void centerOn(LatLng p, {double? zoom}) {
    _stopFollow();
    mc.move(p, zoom ?? math.max(mc.camera.zoom, 15));
  }

  @override
  void fitPts(List<LatLng> pts) {
    _stopFollow();
    _fitRaw(pts);
  }

  @override
  void follow(int? userId) {
    if (s.autoView) s.setAuto(false);
    setState(() {
      _follow = userId;
      _jfollow = null;
    });
    if (userId != null) {
      final p = _partOf(userId);
      if (p != null) mc.move(llOf(p)!, mc.camera.zoom);
    }
  }

  @override
  int? get followId => _follow;

  @override
  void followJ(String? key) {
    if (s.autoView) s.setAuto(false);
    setState(() {
      _jfollow = key;
      _follow = null;
    });
    final p = key == null ? null : jointPerson(s, key);
    if (p != null && llOf(p) != null) mc.move(llOf(p)!, mc.camera.zoom);
  }

  @override
  String? get followJId => _jfollow;

  @override
  Future<LatLng?> pickPoint(String hint) {
    _pick?.complete(null);
    final c = Completer<LatLng?>();
    _closeOverlays();
    setState(() {
      _pick = c;
      _pickHint = hint;
    });
    return c.future;
  }

  @override
  Future<List<LatLng>?> drawArea(String hint, {Color color = accOrange, bool line = false}) {
    _draw?.complete(null);
    final c = Completer<List<LatLng>?>();
    _closeOverlays();
    setState(() {
      _draw = c;
      _drawPts.clear();
      _drawCol = color;
      _drawLine = line;
      _pickHint = hint;
    });
    return c.future;
  }

  void _closeOverlays() {
    if (_sk.currentState?.isDrawerOpen == true) Navigator.of(context).pop();
    _panel = null;
    _camOpen = false;
  }

  /// Seitenfenster zeigen (null = schliessen). Kein Umschalten: nach dem Speichern rufen die Fenster openPanel mit dem
  /// eigenen Fenster auf, das dabei offen bleiben muss (Issue #151: sonst schloss es sich, und der Dialog für den PLS kam nicht).
  @override
  void openPanel(String? p) {
    if (p != null && _sk.currentState?.isDrawerOpen == true) Navigator.of(context).pop();
    setState(() => _panel = p);
  }

  /// Kartenknöpfe: offenes Fenster schliessen, sonst öffnen
  void _togglePanel(String p) => openPanel(_panel == p ? null : p);

  @override
  BuildContext get ctx => context;

  @override
  void closeMenu() {
    if (_sk.currentState?.isDrawerOpen == true) Navigator.of(context).pop();
  }

  /// Eckpunkte des Suchgebiets (key = Teilgebiet), leer ohne berechnetes Gebiet
  List<LatLng> _areaPts([String? key]) {
    final a = s.area;
    final pts = <LatLng>[];
    if (a == null) return pts;
    void add(List<List<LatLng>> polys, List<({LatLng c, double r})> circles) {
      for (final pl in polys) {
        pts.addAll(pl);
      }
      for (final c in circles) {
        final d = c.r / 111320;
        pts.addAll([
          LatLng(c.c.latitude + d, c.c.longitude),
          LatLng(c.c.latitude - d, c.c.longitude),
          LatLng(c.c.latitude, c.c.longitude + d / math.cos(deg2rad(c.c.latitude))),
          LatLng(c.c.latitude, c.c.longitude - d / math.cos(deg2rad(c.c.latitude))),
        ]);
      }
    }

    if (key == null) {
      add(a.polys, a.circles);
    } else {
      final p = a.parts.where((x) => x.key == key).firstOrNull;
      if (p != null) add(p.polys, p.circles);
    }
    return pts;
  }

  @override
  void fitArea([String? key]) {
    final pts = _areaPts(key);
    if (pts.isEmpty) {
      s.toast('Kein Suchgebiet', 'info');
      return;
    }
    fitPts(pts);
    if (MediaQuery.of(context).size.width < 760) setState(() => _panel = null);
  }

  // Einsatzgebiet zeigen (Feedback zu #108, wie focusArea in index.html): nach dem Antippen einer Meldung und nach dem Annehmen.
  // Suchgebiet mit den PLS, ohne Einsatzkräfte; solange das Suchgebiet noch berechnet wird, die PLS. Wartet höchstens _areaWaitMs,
  // ersetzt die Startansicht und endet beim Verschieben der Karte von Hand.
  void _onFocusReq() {
    if (IncPage.focusReq.value != widget.account.id) return;
    IncPage.focusReq.value = null;
    focusArea();
  }

  @override
  void focusArea() {
    _areaFocus = DateTime.now().millisecondsSinceEpoch;
    if (mounted && MediaQuery.of(context).size.width < 760) {
      _sk.currentState?.closeDrawer();
      setState(() => _panel = null);
    }
    _focusNow();
  }

  void _focusNow() {
    final i = s.inc;
    if (_areaFocus == null || !_mapReady || i == null) return;
    if (DateTime.now().millisecondsSinceEpoch - _areaFocus! > _areaWaitMs) {
      _areaFocus = null;
      return;
    }
    final area = s.feat('area') ? _areaPts() : <LatLng>[];
    final pls = s.plsList(), on = pls.where((p) => p.on).toList();
    final pts = [...area, ...(on.isNotEmpty ? on : pls).map((p) => LatLng(p.lat, p.lon))];
    if (pts.isEmpty) return; // noch kein PLS: beim nächsten Polling
    // Nur bei geändertem Ziel neu ausrichten (Issue #225), sonst springt die Karte bei jeder Aktualisierung auf dieselben PLS zurück
    final k = '$_areaFocus|${pts.map((p) => '${p.latitude.toStringAsFixed(5)},${p.longitude.toStringAsFixed(5)}').join(';')}';
    if (area.isEmpty && k == _areaKey) return;
    _areaKey = k;
    if (area.isNotEmpty || !s.feat('area')) _areaFocus = null;
    _fitted = ji(i['id']);
    _homeDone = true;
    _follow = null;
    _jfollow = null;
    if (s.autoView) s.setAuto(false);
    _fitRaw(pts);
  }

  @override
  void openRd() => openPanel('rd');

  @override
  void personInfo(String key) {
    final p = _pinfoItems([key]).firstOrNull;
    if (p == null) return;
    _stopFollow();
    centerOn(llOf(p.$1)!);
    setState(() => _pinfo = [key]);
  }

  // ---------- Helikopter ----------
  bool get _airOn => s.inc != null && jb(s.st?['air']);

  void _airPoll() {
    if (!_airOn || !s.vis('air')) {
      _air = null;
      return;
    }
    final n = DateTime.now().millisecondsSinceEpoch;
    if (_airBusy || n - _airLast < 3500) return;
    _airBusy = true;
    _airLast = n;
    s.api.call('incident/air').then((d) => _air = d).catchError((e) => _air = {'air': [], 'err': '$e'}).whenComplete(() {
      _airBusy = false;
      if (mounted) setState(() {});
    });
  }

  // ---------- Kartentipp ----------
  void _onTap(LatLng p) {
    if (_draw != null) {
      setState(() => _drawPts.add(p));
      return;
    }
    if (_pick != null) {
      final c = _pick!;
      setState(() {
        _pick = null;
        _pickHint = null;
      });
      c.complete(p);
      return;
    }
    if (_camOpen) setState(() => _camOpen = false);
    if (_pinfo != null) setState(() => _pinfo = null); // Antippen der leeren Karte schliesst die Personeninfo
  }

  void _cancelPick() {
    final c = _pick, d = _draw;
    setState(() {
      _pick = null;
      _draw = null;
      _pickHint = null;
    });
    c?.complete(null);
    d?.complete(null);
  }

  void _finishDraw() {
    if (_drawPts.length < (_drawLine ? 2 : 3)) {
      s.toast(_drawLine ? 'Mindestens zwei Punkte antippen' : 'Mindestens drei Eckpunkte antippen', 'info');
      return;
    }
    final d = _draw!;
    final pts = List<LatLng>.from(_drawPts);
    setState(() {
      _draw = null;
      _pickHint = null;
      _drawPts.clear();
    });
    d.complete(pts);
  }

  bool get _picking => _pick != null || _draw != null;

  // ---------- Info-Blatt (statt Popup) ----------
  Future<void> _sheet(String title, List<String> lines, {double? lat, double? lon, String? navName, String eta = '', List<Widget> Function(BuildContext)? actions, List<Widget> Function(BuildContext)? extra}) async {
    if (_picking) return;
    await showModalBottomSheet(
        context: context,
        showDragHandle: true,
        builder: (c) => SafeArea(
            child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text(title, style: Theme.of(c).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold)),
                  const SizedBox(height: 4),
                  ...lines.where((l) => l.isNotEmpty).map((l) => Padding(padding: const EdgeInsets.only(top: 2), child: Text(l))),
                  if (lat != null && lon != null && s.fc(lat, lon).isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Mut(s.fc(lat, lon))),
                  if (eta.isNotEmpty) // wann das Suchgebiet diese Stelle erreicht (Issue #258)
                    Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Row(children: [
                          const Icon(Icons.timer_outlined, size: 16, color: Color(0xFFE07B00)),
                          const SizedBox(width: 4),
                          Expanded(child: Text(eta, style: const TextStyle(color: Color(0xFFE07B00), fontWeight: FontWeight.w600))),
                        ])),
                  const SizedBox(height: 10),
                  Wrap(spacing: 8, runSpacing: 6, children: [
                    if (lat != null && lon != null && s.feat('nav'))
                      FilledButton(
                          onPressed: () {
                            Navigator.pop(c);
                            navGo(s, lat, lon, navName ?? title);
                          },
                          child: Text('🧭 Mit ${navApps[navApp(s)]} navigieren')),
                    ...?actions?.call(c),
                  ]),
                  ...?extra?.call(c),
                ]))));
  }

  void _navAsk(double lat, double lon, String name, [List<String> lines = const []]) => _sheet(name, lines, lat: lat, lon: lon);

  // fester Standort (Issue #182): Eigenschaften, Quelle, Navigationspunkte (mehrere: Auswahl), Sperre für die Einsatzleitung
  void _placeSheet(J p) {
    final n = placeNav(p), ll = llOf(p)!;
    _sheet('${placeBadge(s, p)}${js(p['name'])}', [js(p['descr']), placeInfo(s, p), placePropsText(s, p), if (js(p['src_ref']).isNotEmpty) '© OpenStreetMap-Mitwirkende'],
        lat: n.length > 1 ? null : (n.isEmpty ? ll.latitude : n[0].lat),
        lon: n.length > 1 ? null : (n.isEmpty ? ll.longitude : n[0].lon),
        navName: n.length == 1 && n[0].note.isNotEmpty ? '${js(p['name'])} – ${n[0].note}' : js(p['name']),
        eta: s.etaTxt([ll, ...placePts(p)]),
        actions: (c) => [
              if (n.length > 1 && s.feat('nav'))
                FilledButton(
                    onPressed: () {
                      Navigator.pop(c);
                      placeNavGo(context, s, p);
                    },
                    child: Text('🧭 Navigieren (${n.length} Ziele)')),
              if (stopToggleOk(s, p))
                OutlinedButton(
                    onPressed: () {
                      Navigator.pop(c);
                      stopToggle(s, p);
                    },
                    child: Text(stopOn(s, p) ? '⛔ Sperre aufheben (Einsatz)' : '⛔ Sperre wieder berücksichtigen')),
            ],
        extra: (c) => placeDocsBox(context, c, s, p)); // Dokumente zum Standort (Issue #229)
  }

  // Objekt der Geodaten-Ebene: Angaben, Quelle, 🧭; Einsatzleitung als Markierung, mit Recht geo als festen Standort übernehmen
  void _geoSheet(J it) {
    final k = geo.kindOf(js(it['kind'])), nm = geo.name(it), t = jm(it['tags']), pts = it['pts'] is List ? (it['pts'] as List) : null;
    final tg = [if (js(t['operator']).isNotEmpty) 'Betreiber: ${js(t['operator'])}', if (js(t['ref']).isNotEmpty) 'Nr. ${js(t['ref'])}', if (js(t['height']).isNotEmpty) 'Höhe: ${js(t['height'])}'].join(' · ');
    _sheet(nm, ['${js(k?['name'])}${js(it['water']).isNotEmpty ? ' · ${js(it['water'])}' : ''}', tg, 'Geodaten © OpenStreetMap-Mitwirkende, nicht geprüft'],
        lat: jd(it['lat']),
        lon: jd(it['lon']),
        actions: (c) => [
              if (s.inc != null && jb(s.st?['can_manage']) && s.feat('poi'))
                OutlinedButton(
                    onPressed: () {
                      Navigator.pop(c);
                      s.act('incident/poi', {'kind': pts != null ? (jb(it['line']) ? 'line' : 'area') : 'point', 'name': nm, 'color': '#ff9f1c', 'pts': pts ?? [[it['lat'], it['lon']]]}, 'Übernommen');
                    },
                    child: const Text('Als Markierung übernehmen')),
              if (s.can('geo'))
                OutlinedButton(
                    onPressed: () {
                      Navigator.pop(c);
                      s.act('geo/import', {'items': [{...it, 'name': nm}]}, 'Als festen Standort übernommen');
                    },
                    child: const Text('Als festen Standort übernehmen')),
            ]);
  }

  // ---------- Personeninfo (Issue #105, Funktion «pinfo», wie pinfo in index.html) ----------
  // Nicht blockierend: Karte als Marker über der Person, fährt bei jeder Aktualisierung mit, Karte und übrige Elemente bleiben bedienbar.
  // Schliesst über ✕, Antippen der leeren Karte und wenn die Person den Einsatz verlässt, ausgeblendet wird oder keinen Standort mehr hat.
  String _pinfoK(J p, bool ext) => p['jk'] != null ? js(p['jk']) : (ext ? 'x${ji(p['id'])}' : 'u${ji(p['user_id'])}');

  // Name mit Organisation für den Folgen-Chip (Partner)
  String _jName(String k) {
    final p = jointPerson(s, k);
    return p == null ? '' : '${js(p['name'])} (${js(p['org_name'])})';
  }

  void _pinfoOpen(List<(J, bool)> items) {
    if (_picking) return;
    setState(() => _pinfo = items.map((x) => _pinfoK(x.$1, x.$2)).toList());
  }

  List<(J, bool)> _pinfoItems(List<String> keys) {
    final out = <(J, bool)>[];
    if (!s.feat('pinfo') || s.inc == null) return out;
    for (final k in keys) {
      if (k.startsWith('j')) {
        // Partnerorganisation (Issue #60): sichtbar, solange ihr Einsatz eingeblendet ist
        final p = jointPerson(s, k);
        if (p != null && llOf(p) != null) out.add((p, k.startsWith('jx')));
        continue;
      }
      final ext = k.startsWith('x');
      final p = ext
          ? (s.vis('ext') ? _exts.where((e) => _pinfoK(e, true) == k).firstOrNull : null)
          : (s.vis('app') ? _actParts.where((e) => _pinfoK(e, false) == k).firstOrNull : null);
      if (p != null) out.add((p, ext));
    }
    return out;
  }

  Widget _pinfoOne(J p, bool ext) {
    if (p['jk'] != null) return _pinfoJ(p, ext);
    final r = s.roleOf(p['role_id']), uid = ji(p['user_id']), f = !ext && uid != null && _follow == uid;
    final gs = jl(s.st?['groups']), gids = p['groups'] is List ? (p['groups'] as List).map(ji).toList() : const <int?>[];
    final g = ext ? <J>[] : gids.map((id) => gs.where((x) => ji(x['id']) == id).firstOrNull).whereType<J>().toList(); // alle Gruppen, unabhängig von «Farbe beim Namen»
    final sub = [r != null ? js(r['name']) : 'Ohne Spezialrolle', ext ? 'Externe Einsatzkraft' : js(s.modeOf(js(p['mode']))['name'])].where((x) => x.isNotEmpty).join(' · ');
    final loc = [ext ? 'Fester Standort' : 'Standort ${agoS(s.now, jn(p['loc_at']) ?? s.now)}', s.fc(p['lat'], p['lon'])].where((x) => x.isNotEmpty).join(' · ');
    final nav = navBtn(s, p['lat'], p['lon'], js(p['name'])), tel = ext ? null : telBtn(s, p), telT = ext ? null : telTxt(s, p);
    final eta = s.etaTxt([llOf(p)]); // wann das Suchgebiet diese Stelle erreicht (Issue #258)
    return Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
      Row(children: [
        ext ? _personMk(p, ext: true) : avatar(p, r: 22, border: _roleCol(p)),
        const SizedBox(width: 8),
        Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(js(p['name']), style: const TextStyle(fontWeight: FontWeight.bold)),
          Row(children: [
            if (r != null) Padding(padding: const EdgeInsets.only(right: 4), child: Icon(Icons.circle, size: 10, color: hexColor(r['color']))),
            Expanded(child: Mut(sub)),
          ]),
        ])),
      ]),
      if (g.isNotEmpty)
        Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Wrap(
                spacing: 6,
                runSpacing: 4,
                children: g
                    .map((x) => Container(
                        padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                        decoration: BoxDecoration(borderRadius: BorderRadius.circular(999), border: Border.all(color: Colors.white24)),
                        child: Row(mainAxisSize: MainAxisSize.min, children: [
                          Container(width: 10, height: 10, decoration: BoxDecoration(color: hexColor(x['color']), shape: BoxShape.circle, border: Border.all(color: Colors.black38))),
                          const SizedBox(width: 4),
                          Text(js(x['name']), style: const TextStyle(fontSize: 12)),
                        ])))
                    .toList())),
      if (ext && js(p['descr']).isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Text(js(p['descr']))),
      if (telT != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(telT)),
      if (!ext) ?wtLine(s, p), // Wasserzeit (Issue #241)
      Padding(padding: const EdgeInsets.only(top: 4), child: Mut(loc)),
      if (eta.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 2), child: Text(eta, style: const TextStyle(fontSize: 12, color: Color(0xFFFFB35C)))), // Issue #258
      if (!ext || nav != null)
        Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Wrap(spacing: 6, runSpacing: 4, children: [
              if (!ext && uid != null) smallBtn(f ? 'Folgt' : 'Folgen', () => follow(f ? null : uid), primary: f),
              ?nav,
              ?tel,
              if (!ext) ?wtBtn(context, s, p),
            ])),
    ]);
  }

  // Personeninfo einer Einsatzkraft bzw. Externen einer Partnerorganisation: Spezialrolle als Text, ohne Einsatzgruppen und Fahrzeug
  Widget _pinfoJ(J p, bool ext) {
    final k = js(p['jk']), f = _jfollow == k;
    final sub = [js(p['role']).isNotEmpty ? js(p['role']) : 'Ohne Spezialrolle', ext ? 'Externe Einsatzkraft' : js(p['mode']), js(p['org_name'])].where((x) => x.isNotEmpty).join(' · ');
    final loc = [ext ? 'Fester Standort' : (jn(p['loc_at']) != null ? 'Standort ${agoS(s.now, jn(p['loc_at'])!)}' : 'Standort'), s.fc(p['lat'], p['lon'])].where((x) => x.isNotEmpty).join(' · ');
    final nav = navBtn(s, p['lat'], p['lon'], js(p['name'])), tel = ext ? null : telBtn(s, p), telT = ext ? null : telTxt(s, p);
    return Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
      Row(children: [
        avatar(p, r: 22),
        const SizedBox(width: 8),
        Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(js(p['name']), style: const TextStyle(fontWeight: FontWeight.bold)),
          Mut(sub),
        ])),
      ]),
      if (ext && js(p['descr']).isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Text(js(p['descr']))),
      if (telT != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(telT)),
      Padding(padding: const EdgeInsets.only(top: 4), child: Mut(loc)),
      Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Wrap(spacing: 6, runSpacing: 4, children: [
            smallBtn(f ? 'Folgt' : 'Folgen', () => followJ(f ? null : k), primary: f),
            ?nav,
            ?tel,
          ])),
    ]);
  }

  Widget? _pinfoLayer() {
    final it = _pinfo == null ? <(J, bool)>[] : _pinfoItems(_pinfo!);
    if (it.isEmpty) {
      _pinfo = null;
      return null;
    }
    final parts = <Widget>[];
    for (final x in it) {
      if (parts.isNotEmpty) parts.add(const Divider(height: 16));
      parts.add(_pinfoOne(x.$1, x.$2));
    }
    return MarkerLayer(rotate: true, markers: [
      Marker(
          point: llOf(it.first.$1)!,
          width: 290,
          height: 380,
          alignment: Alignment.topCenter,
          child: Align(
              alignment: Alignment.bottomCenter,
              child: Padding(
                  padding: const EdgeInsets.only(bottom: 22),
                  child: GestureDetector(
                      onTap: () {}, // Tipps im Fenster gehen nicht an die Karte (würde es schliessen)
                      child: Material(
                          elevation: 6,
                          color: Theme.of(context).colorScheme.surfaceContainerHigh,
                          borderRadius: BorderRadius.circular(10),
                          child: ConstrainedBox(
                              constraints: const BoxConstraints(maxHeight: 340, maxWidth: 280, minWidth: 200),
                              child: Stack(children: [
                                SingleChildScrollView(padding: const EdgeInsets.fromLTRB(10, 8, 34, 10), child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: parts)),
                                Positioned(
                                    top: 0,
                                    right: 0,
                                    child: IconButton(
                                        tooltip: trn('Infofenster schliessen'),
                                        icon: const Icon(Icons.close, size: 18),
                                        visualDensity: VisualDensity.compact,
                                        onPressed: () => setState(() => _pinfo = null))),
                              ])))))))
    ]);
  }

  // ---------- Ebenen ----------
  Color _roleCol(J p) {
    final r = s.roleOf(p['role_id']);
    if (r != null) return hexColor(r['color']);
    return js(p['color']).isNotEmpty ? hexColor(p['color']) : const Color(0xFF8FB0BD);
  }

  String _ini(J p, {bool ext = false}) {
    if (ext && js(p['abbr']).isNotEmpty) return js(p['abbr']);
    final n = js(p['name']).trim().split(RegExp(r'\s+')).where((x) => x.isNotEmpty).map((x) => x[0]).join();
    return (n.length > 2 ? n.substring(0, 2) : n).toUpperCase();
  }

  Widget _personMk(J p, {bool ext = false}) {
    final col = _roleCol(p), fill = ext && js(p['color']).isNotEmpty ? hexColor(p['color']) : appBlue;
    final ph = js(p['photo']);
    if (!ext && ph.startsWith('data:image/')) return avatar(p, r: 16, border: col);
    final t = _ini(p, ext: ext);
    return Container(
        width: 36,
        height: 36,
        alignment: Alignment.center,
        decoration: BoxDecoration(
            color: fill,
            shape: ext ? BoxShape.rectangle : BoxShape.circle,
            borderRadius: ext ? BorderRadius.circular(6) : null,
            border: Border.all(color: col, width: 3),
            boxShadow: const [BoxShadow(color: Colors.black45, blurRadius: 3)]),
        child: Text(t, style: TextStyle(color: fgOn(fill), fontWeight: FontWeight.bold, fontSize: t.length > 2 ? 10 : 13)));
  }

  String _roleName(J p) => js(s.roleOf(p['role_id'])?['name']);

  Widget _peopleLayer(BuildContext c) {
    final cam = MapCamera.of(c);
    final act = <(J, bool)>[
      if (s.vis('app')) ..._actParts.where((p) => ji(p['user_id']) != s.uid).map((p) => (p, false)),
      if (s.vis('ext')) ..._exts.map((p) => (p, true)),
    ];
    final groups = <(Offset, List<(J, bool)>)>[];
    for (final a in act) {
      final o = cam.latLngToScreenOffset(llOf(a.$1)!);
      final g = groups.where((g) => (g.$1 - o).distance < 40).firstOrNull;
      g != null ? g.$2.add(a) : groups.add((o, [a]));
    }
    return MarkerLayer(
        markers: groups.map((g) {
      final a = g.$2.first.$1, ll = llOf(a)!;
      if (g.$2.length == 1) {
        final ext = g.$2.first.$2;
        return Marker(
            point: ll,
            width: 40,
            height: 40,
            child: GestureDetector(
                onTap: () => s.feat('pinfo')
                    ? _pinfoOpen(g.$2)
                    : _navAsk(ll.latitude, ll.longitude, js(a['name']), [
                        [_roleName(a), if (ext) 'Externe Einsatzkraft' else js(s.modeOf(js(a['mode']))['name'])].where((x) => x.isNotEmpty).join(' · '),
                        if (!ext && a['loc_at'] != null) 'Standort ${agoS(s.now, jn(a['loc_at'])!)}',
                      ]),
                child: Tooltip(message: js(a['name']), child: wtWrap(_personMk(a, ext: ext), ext ? null : wtMk(s, [a])))));
      }
      final same = g.$2.every((x) => geoDist(llOf(x.$1)!, ll) <= 30);
      final names = g.$2.map((x) => js(x.$1['name'])).join(', ');
      return Marker(
          point: ll,
          width: 40,
          height: 40,
          child: GestureDetector(
              onTap: () => same ? (s.feat('pinfo') ? _pinfoOpen(g.$2) : _navAsk(ll.latitude, ll.longitude, names)) : fitPts(g.$2.map((x) => llOf(x.$1)!).toList()),
              child: wtWrap(
                  Container(
                      alignment: Alignment.center,
                      decoration: BoxDecoration(color: appBlue, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3)),
                      child: Text('${g.$2.length}', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold))),
                  wtMk(s, g.$2.where((x) => !x.$2).map((x) => x.$1).toList()))));
    }).toList());
  }

  Widget _label(String t, {Color? bg}) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
      decoration: BoxDecoration(color: (bg ?? Colors.black).withValues(alpha: .65), borderRadius: BorderRadius.circular(4)),
      child: Text(t, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 11)));

  // Bereiche und Linien (Issue #176): kein Symbol in der Mitte wie in der Web-App, nur die Bezeichnung; unsichtbare Fläche zum Antippen
  static const Widget _noDot = SizedBox(width: 24, height: 18);

  Marker _dotMk(LatLng p, Widget dot, String? label, VoidCallback onTap, {double w = 120}) => Marker(
      point: p,
      width: w,
      height: 56,
      alignment: Alignment.center,
      child: GestureDetector(
          onTap: onTap,
          behavior: HitTestBehavior.translucent,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            const SizedBox(height: 10),
            dot,
            if (label != null && label.isNotEmpty) _label(label),
          ])));

  /// Markierung mit Einsatzsymbol (Issue #146): Symbol mit der Mitte bzw. dem unteren Rand (sym_foot, z. B. Einsatzleitung) auf dem Punkt, Name darunter
  Marker _symMk(LatLng p, J m, VoidCallback onTap) {
    const sz = 32.0, h = 96.0;
    final foot = m['sym_foot'] == 1, label = js(m['label']).isEmpty ? js(m['name']) : js(m['label']);
    return Marker(
        point: p,
        width: 130,
        height: h,
        alignment: Alignment.center,
        child: GestureDetector(
            onTap: onTap,
            behavior: HitTestBehavior.translucent,
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              SizedBox(height: foot ? h / 2 - sz : h / 2 - sz / 2),
              symPic(s, js(m['sym']), size: sz),
              if (label.isNotEmpty) _label(label),
            ])));
  }

  List<Widget> _layers(BuildContext c) {
    final i = s.inc, out = <Widget>[];
    // feste Standorte
    if (s.vis('place')) {
      final pl = s.places.where((p) => placeShown(s, p) && !s.poiHide.contains('f${p['id']}')).toList();
      final lbl = pcLbl(s);
      final areas = pl.where(placeArea).toList(), lines = pl.where(placeLine).toList();
      // feste Linien (Issue #134, z. B. Fahrrinnen): breiter gestrichelter Strich, Marker und Navigation auf halber Länge
      if (lines.isNotEmpty) {
        out.add(PolylineLayer(
            polylines: lines
                .map((p) =>
                    Polyline(points: placePts(p), color: hexColor(p['color']), strokeWidth: 4, pattern: StrokePattern.dashed(segments: const [14, 7])))
                .toList()));
      }
      if (areas.isNotEmpty) {
        out.add(PolygonLayer(
            polygons: areas
                .map((p) => Polygon(
                    points: placePts(p),
                    color: hexColor(p['color']).withValues(alpha: .15),
                    borderColor: hexColor(p['color']),
                    borderStrokeWidth: 2,
                    pattern: StrokePattern.dashed(segments: const [8, 6])))
                .toList()));
      }
      out.add(MarkerLayer(
          markers: pl.map((p) {
        final ll = llOf(p)!, col = hexColor(p['color']), area = placeArea(p), line = placeLine(p);
        return _dotMk(
            ll,
            area || line
                ? _noDot
                : Container(
                    width: 28,
                    height: 22,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(color: col, borderRadius: BorderRadius.circular(5), border: Border.all(color: Colors.white, width: 2)),
                    child: Text(js(p['abbr']).isEmpty ? '⌂' : js(p['abbr']), style: TextStyle(color: fgOn(col), fontSize: 10, fontWeight: FontWeight.bold))),
            lbl ? '${placeBadge(s, p)}${js(p['name'])}' : null,
            () => _placeSheet(p));
      }).toList()));
    }
    // Geodaten-Ebene (Issue #182): grau, gestrichelt, Kürzel der Objektart
    // mc.camera erst nach onMapReady: beim ersten Aufbau ist die Karte noch nicht gezeichnet, der Zugriff wirft und die Seite bleibt grau
    final gi = _mapReady ? geo.items(mc.camera) : const <J>[];
    if (gi.isNotEmpty) {
      const gc = Color(0xFF5C677D);
      final gl = gi.where((it) => it['pts'] is List && jb(it['line'])).toList(), ga = gi.where((it) => it['pts'] is List && !jb(it['line'])).toList();
      List<LatLng> pts(J it) => (it['pts'] as List).whereType<List>().map((q) => LatLng(jd(q[0])!, jd(q[1])!)).toList();
      if (gl.isNotEmpty) out.add(PolylineLayer(polylines: gl.map((it) => Polyline(points: pts(it), color: gc, strokeWidth: 2, pattern: StrokePattern.dashed(segments: const [3, 5]))).toList()));
      if (ga.isNotEmpty) {
        out.add(PolygonLayer(
            polygons: ga.map((it) => Polygon(points: pts(it), color: gc.withValues(alpha: .08), borderColor: gc, borderStrokeWidth: 2, pattern: StrokePattern.dashed(segments: const [3, 5]))).toList()));
      }
      out.add(MarkerLayer(
          markers: gi
              .map((it) => _dotMk(
                  LatLng(jd(it['lat'])!, jd(it['lon'])!),
                  Container(
                      width: 24,
                      height: 18,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(color: gc.withValues(alpha: .85), borderRadius: BorderRadius.circular(4), border: Border.all(color: Colors.white, width: 1.5)),
                      child: Text(js(geo.kindOf(js(it['kind']))?['abbr']), style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.bold))),
                  null,
                  () => _geoSheet(it)))
              .toList()));
    }
    // Messstationen Pegel & Abfluss (Issue #165), auch ohne Einsatz (persönliche)
    final hy = hydroLayer(s, (id) {
      final st = s.hyStation(id);
      if (st != null) {
        _sheet(hyName(st), hyPopLines(s, id),
            lat: jd(st['lat']),
            lon: jd(st['lon']),
            actions: (c) => [
              OutlinedButton(onPressed: () => hyOpenBafu(id), child: const Text('Stationsseite BAFU')),
              if (s.hyFlow[id] != null && !s.demo) OutlinedButton(onPressed: () => openWeb(c, s, 'kennlinie.html?st=$id'), child: const Text('Kennlinie')),
            ],
            extra: (c) => hyFpExtra(c, s, id, hyName(st), (v, src) => s.act('incident/flow', {'flow_ms': v, 'src': src}, 'Fliessgeschwindigkeit übernommen')));
      }
    });
    out.addAll(flowLayers(s)); // Fliessgeschwindigkeit je Abschnitt (Issue #254), unter den Stationen
    if (hy != null) out.add(hy);
    // Fahrzeuge (Issue #177): je Kette ein Marker beim obersten Fahrzeug, auch ohne Einsatz (Sichtbarkeit bestimmt der Server)
    if (s.vis('veh') && vehOf(s) != null) {
      out.add(MarkerLayer(
          markers: vehGroups(s).map((g) {
        // getrennt am selben Ort stehende Ketten untereinander in einem Marker
        final r = g.first, cs = [for (final x in g) (x, vehKids(s, ji(x['id'])))], all = [for (final c in cs) ...[c.$1, ...c.$2]];
        final n = cs.map((c) => 1 + c.$2.length).reduce((a, b) => a > b ? a : b);
        return Marker(
            point: llOf(r)!,
            width: 60.0 + 70 * n,
            height: 14.0 + 28 * g.length,
            alignment: Alignment.topCenter, // Spitze unten am Standort
            child: GestureDetector(
                onTap: () => _sheet(cs.map((c) => [c.$1, ...c.$2].map((v) => js(v['name'])).join(' + ')).join(' · '),
                    [for (final c in cs) ...vehSheetLines(s, c.$1, c.$2), if (g.length > 1) 'Getrennt am selben Ort'],
                    lat: jd(r['lat']), lon: jd(r['lon']), actions: (c) => [for (final v in all) ...vehBtns(context, s, v, before: () => Navigator.pop(c))]),
                child: Align(alignment: Alignment.bottomCenter, child: vehGroupChip(s, g))));
      }).toList()));
    }
    if (i == null) {
      _selfLayer(out);
      return out;
    }
    _othLayers(out); // übrige laufende Einsätze (Issue #167), unter der Lage des angezeigten
    // Suchgebiet
    final a = s.area;
    if (a != null && s.vis('area')) {
      if (a.circles.isNotEmpty) {
        out.add(CircleLayer(
            circles: a.circles
                .map((x) => CircleMarker(
                    point: x.c, radius: x.r, useRadiusInMeter: true, color: accRed.withValues(alpha: .12), borderColor: accRed, borderStrokeWidth: 2))
                .toList()));
      }
      if (a.polys.isNotEmpty) {
        out.add(PolygonLayer(
            polygons: a.polys.map((pl) => Polygon(points: pl, color: accRed.withValues(alpha: .28), borderColor: accRed, borderStrokeWidth: 1)).toList()));
      }
      if (a.lines.isNotEmpty) out.add(PolylineLayer(polylines: a.lines.map((l) => Polyline(points: l, color: accRed, strokeWidth: 3)).toList()));
    }
    // Bereiche und Markierungen
    final ps = s.pois.where((p) => p['removed'] != 1 && p['removed'] != true && !s.poiHide.contains('${p['id']}')).toList();
    final ars = ps.where((p) => js(p['kind']) == 'area' && s.vis('ar')).toList(), pts = ps.where((p) => js(p['kind']) == 'point' && s.vis('pt')).toList();
    // Linien der Einsatzleitung (Issue #150): durchgezogen (feste Linien gestrichelt), Marker und Navigation auf halber Länge
    final lns = ps.where((p) => js(p['kind']) == 'line' && s.vis('ln')).toList();
    if (lns.isNotEmpty) {
      out.add(PolylineLayer(polylines: lns.map((p) => Polyline(points: poiPts(p), color: hexColor(p['color']), strokeWidth: 4)).toList()));
    }
    if (ars.isNotEmpty) {
      out.add(PolygonLayer(
          polygons: ars
              .map((p) => Polygon(points: poiPts(p), color: hexColor(p['color']).withValues(alpha: .25), borderColor: hexColor(p['color']), borderStrokeWidth: 2))
              .toList()));
    }
    out.add(MarkerLayer(markers: [
      ...ars.map((p) {
        final ll = poiPt(p)!;
        return _dotMk(ll, _noDot, js(p['label']).isEmpty ? js(p['name']) : js(p['label']),
            () => _poiSheet(p, ll));
      }),
      ...lns.map((p) {
        final ll = poiPt(p)!;
        return _dotMk(ll, _noDot, js(p['label']).isEmpty ? js(p['name']) : js(p['label']), () => _poiSheet(p, ll));
      }),
      ...pts.where((p) => p['sym'] != null).map((p) => _symMk(poiPt(p)!, p, () => _poiSheet(p, poiPt(p)!))),
      ...pts.where((p) => p['sym'] == null).map((p) {
        final ll = poiPt(p)!, col = hexColor(p['color']);
        return _dotMk(
            ll,
            Container(width: 18, height: 18, decoration: BoxDecoration(color: col, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3))),
            js(p['label']).isEmpty ? js(p['name']) : js(p['label']),
            () => _poiSheet(p, ll));
      }),
    ]));
    // PLS
    if (s.vis('pls')) {
      out.add(MarkerLayer(
          markers: s
              .plsList()
              .map((p) => Marker(
                  point: LatLng(p.lat, p.lon),
                  width: 26,
                  height: 26,
                  child: GestureDetector(
                      onTap: () => _navAsk(p.lat, p.lon, p.label, ['Beginn der Drift ${fmtDT(p.at ?? jn(i['alarm_at']))}', if (!p.on) 'zählt nicht fürs Suchgebiet']),
                      child: Opacity(
                          opacity: p.on ? 1 : .45,
                          child: Container(
                              decoration: BoxDecoration(
                                  color: accRed, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3), boxShadow: const [BoxShadow(color: Colors.black54, blurRadius: 3)]),
                              child: const Center(child: Icon(Icons.close, size: 14, color: Colors.white)))))))
              .toList()));
    }
    // Rettlinge und frühere Rettling-Markierungen
    if (s.vis('res') && s.feat('res')) {
      out.add(MarkerLayer(markers: [
        ...s.rescuees.where((r) => r['lat'] != null).map((r) {
          final ok = r['rescued_at'] != null, ll = llOf(r)!;
          return _dotMk(
              ll,
              Container(
                  width: 30,
                  height: 30,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: ok ? okGreen : accOrange, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3)),
                  child: Text(ok ? '✓' : 'R', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold))),
              js(r['name']),
              () => _sheet(js(r['name']), [js(r['description']), ok ? 'Gerettet ${fmtT(jn(r['rescued_at']))}' : 'Standort bekannt'],
                  lat: ll.latitude, lon: ll.longitude, actions: (c) => [OutlinedButton(onPressed: () {
                        Navigator.pop(c);
                        openPanel('res');
                      }, child: const Text('Rettlinge'))]),
              w: 130);
        }),
        ...jl(s.st?['marks']).where((x) => x['lat'] != null).map((x) {
          final ll = llOf(x)!;
          return _dotMk(
              ll,
              Container(
                  width: 28,
                  height: 28,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: accRed, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 2)),
                  child: const Text('R', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold))),
              null,
              () => _navAsk(ll.latitude, ll.longitude, 'Rettling', ['Rettling – ${jb(x['manual']) ? 'manuell (Einsatzleitung)' : js(x['name'])} · ${fmtT(jn(x['ts']))}']));
        }),
      ]));
    }
    // Nachrichten-Markierungen
    if (s.vis('mm') && s.feat('msg')) {
      out.add(MarkerLayer(
          markers: jl(s.st?['msg_marks'])
              .map((x) => Marker(
                  point: llOf(x)!,
                  width: 30,
                  height: 30,
                  child: GestureDetector(
                      onTap: () => _sheet(js(x['from_name']), ['Nachricht · ${fmtT(jn(x['created']))}', js(x['text'])],
                          lat: jd(x['lat']),
                          lon: jd(x['lon']),
                          navName: 'Markierung von ${js(x['from_name'])}',
                          actions: (c) => [
                                if (ji(x['from_user']) == s.uid || s.canManage)
                                  OutlinedButton(
                                      onPressed: () async {
                                        Navigator.pop(c);
                                        if (await confirmDlg(context, 'Kartenmarkierung dieser Nachricht entfernen? Die Nachricht selbst bleibt erhalten.')) {
                                          await s.act('incident/message/unmark', {'id': x['id']});
                                        }
                                      },
                                      child: const Text('Markierung entfernen'))
                              ]),
                      child: Container(
                          alignment: Alignment.center,
                          decoration: BoxDecoration(color: const Color(0xFF1D7FD1), borderRadius: BorderRadius.circular(8), border: Border.all(color: Colors.white, width: 2)),
                          child: const Text('✉', style: TextStyle(color: Colors.white))))))
              .toList()));
    }
    // Einsatzkräfte und Externe (gruppiert)
    out.add(Builder(builder: _peopleLayer));
    // Personeninfo (Issue #105) über der Person
    final pi = _pinfoLayer();
    if (pi != null) out.add(pi);
    // Helikopter
    if (_airOn && s.vis('air') && _air != null) {
      final now = jn(_air!['now']) ?? s.now;
      out.add(MarkerLayer(
          markers: jl(_air!['air']).where((x) => x['lat'] != null).map((x) {
        final resc = js(x['rescue']).isNotEmpty, heli = resc || x['cat'] == 'A7';
        final col = resc ? const Color(0xFFE30613) : (heli ? const Color(0xFFFFD23F) : const Color(0xFF7FC8FF));
        final name = resc ? '${js(x['rescue'])}${js(x['cs']).isNotEmpty ? ' ${js(x['cs'])}' : ''}' : (js(x['cs']).isNotEmpty ? js(x['cs']) : (js(x['reg']).isNotEmpty ? js(x['reg']) : js(x['hex']).toUpperCase()));
        final alt = jb(x['gnd']) ? 'am Boden' : (x['alt'] == null ? 'Höhe ?' : '${((jd(x['alt']) ?? 0) * .3048).round()} m');
        final old = now - (jn(x['at']) ?? now) > 20;
        return Marker(
            point: llOf(x)!,
            width: 120,
            height: 50,
            child: GestureDetector(
                onTap: () => _sheet(name, [
                      resc ? 'Rettungshelikopter' : (heli ? 'Helikopter' : 'Luftfahrzeug'),
                      [js(x['type']), js(x['reg'])].where((e) => e.isNotEmpty).join(' · '),
                      'Höhe $alt${x['gs'] != null ? ' · ${s.kmh(((jd(x['gs']) ?? 0) * 1.852).round())}' : ''}',
                      if (x['at'] != null) 'Stand ${fmtT(jn(x['at']))}',
                    ], lat: jd(x['lat']), lon: jd(x['lon'])),
                child: Opacity(
                    opacity: old ? .5 : 1,
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      Transform.rotate(
                          angle: deg2rad((jd(x['trk']) ?? 0)),
                          child: Icon(heli ? Icons.navigation : Icons.flight, color: col, size: 26, shadows: const [Shadow(color: Colors.black, blurRadius: 3)])),
                      _label('$name · $alt'),
                    ]))));
      }).toList()));
    }
    // Flussdistanz
    if (_panel == 'rd' || rd.a != null) out.addAll(rdLayers(rd));
    out.addAll(ccPreviewLayers(s, _panel)); // Vorschau eines Einsatzkonzepts (Issue #260)
    // Bereich zeichnen
    if (_draw != null && _drawPts.isNotEmpty) {
      out.add(PolylineLayer(polylines: [Polyline(points: [..._drawPts, if (_drawPts.length > 2 && !_drawLine) _drawPts.first], color: _drawCol, strokeWidth: 3)]));
      out.add(CircleLayer(circles: _drawPts.map((p) => CircleMarker(point: p, radius: 6, color: _drawCol, borderColor: Colors.white, borderStrokeWidth: 2)).toList()));
    }
    _selfLayer(out);
    final so = sosLayer(s); // Notruf (Issue #240) zuoberst
    if (so != null) out.add(so);
    return out;
  }

  /// eigener Standort (blauer Punkt, Issue #118), auch ohne Einsatz (Issue #172: stand bisher hinter dem Abbruch ohne Einsatz)
  void _selfLayer(List<Widget> out) {
    final me = s.selfAt;
    if (me == null) return;
    final acc = s.manualPos == null ? s.devPos?.accuracy : null;
    out.add(CircleLayer(circles: [
      if (acc != null && acc > 5) CircleMarker(point: me, radius: acc, useRadiusInMeter: true, color: const Color(0x332196F3), borderColor: const Color(0x662196F3), borderStrokeWidth: 1),
      CircleMarker(point: me, radius: 8, color: const Color(0xFF2196F3), borderColor: Colors.white, borderStrokeWidth: 3),
    ]));
  }

  void _poiSheet(J p, LatLng ll) {
    final what = p['sym'] != null ? js(p['sym_name']) : poiKindName(p); // Einsatzsymbol (Issue #146): Name des Symbols
    _sheet(js(p['label']).isEmpty ? js(p['name']) : js(p['label']), [what, js(p['by_name']).isNotEmpty ? 'von ${js(p['by_name'])}' : ''],
        lat: ll.latitude,
        lon: ll.longitude,
        eta: s.etaTxt(p['kind'] == 'point' ? poiPts(p) : [poiPt(p), ...poiPts(p)]),
        actions: (c) => [
              if (s.canManage)
                OutlinedButton(
                    onPressed: () async {
                      Navigator.pop(c);
                      if (await confirmDlg(context, '$what entfernen?', danger: true, ok: 'Entfernen')) {
                        await s.act('incident/poi/remove', {'id': p['id']});
                      }
                    },
                    child: const Text('Entfernen')),
            ]);
  }

  // ---------- Parallele Einsätze (Issue #167, drawOthers in index.html) ----------
  /// Lage der übrigen laufenden Einsätze: blass, Rand in der Farbe des Einsatztyps; Antippen → «Diesen Einsatz anzeigen»
  void _othLayers(List<Widget> out) {
    final os = s.others.where((o) => !jb(o['down']) && !s.othHide.contains(IncStore.othK(o))).toList();
    if (os.isEmpty) return;
    final polys = <Polygon>[], lines = <Polyline>[], mks = <Marker>[];
    String ini(dynamic n) {
      final t = js(n).trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty).map((w) => w[0]).take(3).join().toUpperCase();
      return t.isEmpty ? '?' : t;
    }
    for (final o in os) {
      // verknüpfter Einsatz einer Partnerorganisation (Issue #60): Angaben stehen im Eintrag selbst, nicht in incidents
      final jt = jb(o['joint']), id = ji(o['id'])!, x = jt ? o : (s.incOf(id) ?? {}), col = hexColor(js(x['kind_color']).isEmpty ? '#888888' : x['kind_color']);
      final nm = '${jt ? '${js(o['org_name'])} · ' : ''}${js(x['kind_name']).isEmpty ? 'Einsatz' : js(x['kind_name'])}${js(x['message']).isNotEmpty ? ': ${js(x['message'])}' : ''}';
      void tap(String t, LatLng p) => _sheet(t, [nm, if (jt) 'Partnerorganisation (eigener verknüpfter Einsatz)'], lat: p.latitude, lon: p.longitude, actions: (c) => [
            if (!jt)
              OutlinedButton(
                  onPressed: () {
                    Navigator.pop(c);
                    s.setSel(id);
                  },
                  child: const Text('Diesen Einsatz anzeigen')),
          ]);
      Widget chip(String t, {bool sq = false}) => Opacity(
          opacity: .8,
          child: Container(
              constraints: const BoxConstraints(minWidth: 22),
              height: 22,
              padding: const EdgeInsets.symmetric(horizontal: 3),
              alignment: Alignment.center,
              decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(sq ? 3 : 11), border: Border.all(color: col, width: 3)),
              child: Text(t, style: const TextStyle(color: Color(0xFF333333), fontSize: 10, fontWeight: FontWeight.bold))));
      void mk(LatLng p, Widget w, String t) => mks.add(Marker(point: p, width: 44, height: 26, child: GestureDetector(onTap: () => tap(t, p), child: Center(child: w))));
      for (final p in jl(o['pls'])) {
        final ll = llOf(p);
        if (ll == null) continue;
        mk(
            ll,
            Opacity(
                opacity: .6,
                child: Container(
                    width: 22,
                    height: 22,
                    decoration: BoxDecoration(color: col, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3)),
                    child: const Center(child: Icon(Icons.close, size: 12, color: Colors.white)))),
            'PLS');
      }
      for (final p in jl(o['pois'])) {
        final pts = poiPts(p), k = js(p['kind']), name = js(p['name']).isNotEmpty ? js(p['name']) : (js(p['sym_name']).isNotEmpty ? js(p['sym_name']) : 'Markierung');
        if (pts.isEmpty) continue;
        if (k == 'area' && pts.length > 2) {
          polys.add(Polygon(points: pts, color: col.withValues(alpha: .06), borderColor: col, borderStrokeWidth: 2, pattern: StrokePattern.dashed(segments: const [4, 4])));
          final c = poiPt(p);
          if (c != null) mks.add(Marker(point: c, width: 30, height: 30, child: GestureDetector(onTap: () => tap(name, c), behavior: HitTestBehavior.translucent, child: const SizedBox())));
        } else if (k == 'line' && pts.length > 1) {
          lines.add(Polyline(points: pts, color: col.withValues(alpha: .7), strokeWidth: 3, pattern: StrokePattern.dashed(segments: const [4, 6])));
          final c = poiPt(p);
          if (c != null) mks.add(Marker(point: c, width: 30, height: 30, child: GestureDetector(onTap: () => tap(name, c), behavior: HitTestBehavior.translucent, child: const SizedBox())));
        } else {
          mk(pts.first, chip('⚑'), name);
        }
      }
      for (final r in jl(o['res'])) {
        final ll = llOf(r);
        if (ll != null) mk(ll, chip(jb(r['rescued']) ? '✓' : 'R'), 'Rettling ${js(r['name'])}');
      }
      // Einsatzkräfte und Externe der Partner: Antippen öffnet wie bei den eigenen die Personeninfo (Folgen, 🧭, Anruf)
      void pk(LatLng p, Widget w, String t, J e) => mks.add(Marker(
          point: p,
          width: 44,
          height: 26,
          child: GestureDetector(onTap: () => s.feat('pinfo') ? _pinfoOpen([(e, e['ext'] != null)]) : tap(t, p), child: Center(child: w))));
      final jp = jt ? jointPpl(o) : <J>[];
      for (final r in jl(o['ext'])) {
        final ll = llOf(r);
        if (ll == null) continue;
        final w = chip(js(r['abbr']).isNotEmpty ? js(r['abbr']) : ini(r['name']), sq: true), t = '${js(r['name'])} (extern)';
        final e = jp.where((x) => x['ext'] != null && ji(x['id']) == ji(r['id'])).firstOrNull;
        e != null ? pk(ll, w, t, e) : mk(ll, w, t);
      }
      for (final p in jl(o['ppl'])) {
        final ll = llOf(p);
        if (ll == null) continue;
        final w = chip(ini(p['name'])), t = '${js(p['name'])}${js(p['role']).isNotEmpty ? ' (${js(p['role'])})' : ''}';
        final e = jp.where((x) => x['ext'] == null && ji(x['id']) == ji(p['id'])).firstOrNull;
        e != null ? pk(ll, w, t, e) : mk(ll, w, t);
      }
      // feste Standorte und Fahrzeuge der Partnerorganisation (Issue #60)
      for (final f in jl(o['places'])) {
        final pts = poiPts(f);
        final c = llOf(f), fc = js(f['color']).isNotEmpty ? hexColor(f['color']) : col, name = js(f['name']);
        if (pts.length > 1 && jb(f['line'])) {
          lines.add(Polyline(points: pts, color: fc.withValues(alpha: .7), strokeWidth: 3, pattern: StrokePattern.dashed(segments: const [12, 6])));
          if (c != null) mks.add(Marker(point: c, width: 30, height: 30, child: GestureDetector(onTap: () => tap(name, c), behavior: HitTestBehavior.translucent, child: const SizedBox())));
        } else if (pts.length > 2) {
          polys.add(Polygon(points: pts, color: fc.withValues(alpha: .06), borderColor: fc, borderStrokeWidth: 2, pattern: StrokePattern.dashed(segments: const [12, 6])));
          if (c != null) mks.add(Marker(point: c, width: 30, height: 30, child: GestureDetector(onTap: () => tap(name, c), behavior: HitTestBehavior.translucent, child: const SizedBox())));
        } else if (c != null) {
          mk(c, chip(js(f['abbr']).isNotEmpty ? js(f['abbr']) : ini(name), sq: true), name);
        }
      }
      final vl = o['veh'] is Map ? jl(o['veh']['list']) : jl(o['veh']);
      for (final v in vl.where((v) => v['carrier_id'] == null)) {
        final ll = llOf(v);
        if (ll != null) mk(ll, chip(js(v['abbr']).isNotEmpty ? js(v['abbr']) : '🚐', sq: true), '${js(v['name'])} (Fahrzeug)');
      }
    }
    if (lines.isNotEmpty) out.add(PolylineLayer(polylines: lines));
    if (polys.isNotEmpty) out.add(PolygonLayer(polygons: polys));
    if (mks.isNotEmpty) out.add(MarkerLayer(markers: mks));
  }

  // ---------- Fenster «Ansicht» ----------
  void _viewBox() {
    showModalBottomSheet(
        context: context,
        showDragHandle: true,
        isScrollControlled: true,
        builder: (c) => ListenableBuilder(
            listenable: s,
            builder: (c, _) {
              // ohne Einsatz (homeCats): feste Standorte, persönliche Messstationen und Geodaten-Ebene (Issue #182)
              final cats = s.inc != null
                  ? s.viewCats()
                  : s.viewCats().where((v) => (v.$1 == 'place' && s.places.isNotEmpty) || (v.$1 == 'hydro' && s.hyMine.isNotEmpty) || (v.$1 == 'flow' && s.flowMapInfo != null) || v.$1 == 'geo' || (v.$1 == 'veh' && vehList(s).any((x) => llOf(x) != null))).toList();
              return SafeArea(
                  child: ConstrainedBox(
                      constraints: BoxConstraints(maxHeight: MediaQuery.of(c).size.height * .75),
                      child: ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(16, 0, 16, 16), children: [
                        Text('Grundkarte', style: Theme.of(c).textTheme.titleSmall),
                        RadioGroup<String>(
                            groupValue: s.base,
                            onChanged: (v) => v == null ? null : s.setBase(v),
                            child: Column(
                                children: s.maps.map((m) => RadioListTile<String>(dense: true, value: m.k, title: Text(m.label))).toList())),
                        if (cats.isNotEmpty) ...[
                          const Divider(),
                          Text('Auf der Karte', style: Theme.of(c).textTheme.titleSmall),
                          for (final v in cats) ...[
                            CheckboxListTile(dense: true, value: s.vis(v.$1), onChanged: (x) => s.setVis([v.$1], x == true), title: Text(v.$2)),
                            if (v.$1 == 'place') ..._viewPlaceCats(),
                            if (v.$1 == 'geo') ..._viewGeoKinds(),
                            if (v.$1 == 'flow' && s.flowMapInfo != null) ..._viewFlowAll(),
                          ],
                          if (cats.length > 1)
                            Wrap(spacing: 8, children: [
                              OutlinedButton(onPressed: () => s.setVis(cats.map((v) => v.$1), true), child: const Text('Alle einblenden')),
                              OutlinedButton(onPressed: () => s.setVis(cats.map((v) => v.$1), false), child: const Text('Alle ausblenden')),
                            ]),
                        ],
                        // übrige laufende Einsätze (Issue #167, othView), je Einsatz ein-/ausblendbar
                        if (s.others.isNotEmpty) ...[
                          const Divider(),
                          Text('Weitere Einsätze', style: Theme.of(c).textTheme.titleSmall),
                          for (final o in s.others)
                            Builder(builder: (_) {
                              final x = jb(o['joint']) ? o : (s.incOf(ji(o['id'])) ?? {});
                              return CheckboxListTile(
                                  dense: true,
                                  value: !s.othHide.contains(IncStore.othK(o)),
                                  onChanged: (v) => s.setOthHide(IncStore.othK(o), v != true),
                                  title: Text.rich(TextSpan(children: [
                                    if (jb(o['joint'])) TextSpan(text: '${js(o['org_name'])} ', style: const TextStyle(fontWeight: FontWeight.w600)),
                                    WidgetSpan(alignment: PlaceholderAlignment.middle, child: Chip2(js(x['kind_name']), color: hexColor(x['kind_color']))),
                                    TextSpan(text: ' ${js(x['message'])}${jb(o['down']) ? ' (nicht erreichbar)' : ''}'),
                                  ])));
                            }),
                        ],
                        if (_airOn) Padding(padding: const EdgeInsets.only(top: 8), child: Mut(_airInfo(), size: 12)),
                      ])));
            }));
  }

  /// unter «Fliessgeschwindigkeit je Abschnitt»: «Ganzer Flusslauf» mit Legende der Farben (viewFlowAll)
  List<Widget> _viewFlowAll() {
    Widget sub(Widget w) => Padding(padding: const EdgeInsets.only(left: 24), child: w);
    return [
      sub(CheckboxListTile(dense: true, value: s.flAll, onChanged: (x) => s.setFlAll(x == true), title: Text('Ganzer Flusslauf (alle ${ji(s.flowMapInfo?['n']) ?? 0} Abschnitte)'))),
      sub(Wrap(spacing: 10, children: [
        for (final k in ['stau', 'schwellen', 'eng', 'frei'])
          Text.rich(TextSpan(children: [TextSpan(text: '■ ', style: TextStyle(color: flkOf(k).$2)), TextSpan(text: flkOf(k).$1)]), style: const TextStyle(fontSize: 12)),
      ])),
    ];
  }

  /// unter «Geodaten»: je Objektart ein Häkchen (pro Gerät) und der Stand (viewGeoKinds, Issue #182)
  List<Widget> _viewGeoKinds() {
    Widget sub(Widget w) => Padding(padding: const EdgeInsets.only(left: 24), child: w);
    return [
      if (s.vis('geo'))
        for (final k in s.geoKinds)
          sub(CheckboxListTile(dense: true, value: !s.geoOff.contains(js(k['k'])), onChanged: (x) => s.setGeoOff(js(k['k']), x != true), title: Text('${js(k['icon'])} ${js(k['name'])}'.trim()))),
      sub(Mut(geo.info(mc.camera), size: 12)),
    ];
  }

  /// unter «Feste Standorte»: Kategorien (nur wenn ein Standort eine hat) und «Namen auf der Karte» (viewPlaceCats, Issue #151)
  List<Widget> _viewPlaceCats() {
    final cs = placeCatsUsed(s);
    if (cs.isEmpty) return [];
    Widget sub(Widget w) => Padding(padding: const EdgeInsets.only(left: 24), child: w);
    return [
      if (cs.any((c) => c.id != 0))
        for (final c in cs)
          sub(CheckboxListTile(
              dense: true,
              value: pcOn(s, c.id),
              onChanged: (x) {
                setPlaceCat(s, [c.id], x == true);
                if (x == true && !s.vis('place')) s.setVis(['place'], true);
              },
              title: Text('${c.name} (${c.n})'))),
      sub(CheckboxListTile(dense: true, value: pcLbl(s), onChanged: (x) => setPlaceCat(s, ['lbl'], x == true), title: const Text('Namen auf der Karte'))),
      if (pcOwn(s)) sub(Align(alignment: Alignment.centerLeft, child: TextButton(onPressed: () => setPlaceCat(s, null, true), child: const Text('Standard der Verwaltung')))),
    ];
  }

  String _airInfo() {
    if (!s.vis('air')) return 'Helikopter ausgeblendet.';
    final d = _air;
    if (d == null) return 'Luftlage wird geladen …';
    if (d['err'] != null) return '⚠ ${d['err']}';
    if (d['info'] != null) return js(d['info']);
    final n = jl(d['air']).length;
    return 'Helikopter: ${n > 0 ? '$n im Umkreis' : 'keine im Umkreis'} von ${js(d['radius_km'])} km um Einsatz und Suchgebiet'
        '${d['src'] is Map ? ' · Quelle ${js(jm(d['src'])['name'])}' : ''}${d['at'] != null ? ' · Stand ${fmtT(jn(d['at']))}' : ''}. Tief fliegende Helikopter können fehlen.';
  }

  // ---------- Kartenknöpfe ----------
  Widget _fab(String tip, Widget icon, VoidCallback onTap, {int? count, Color? countCol, bool active = false}) => Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Stack(clipBehavior: Clip.none, children: [
        FloatingActionButton.small(
            heroTag: tip,
            tooltip: trn(tip),
            backgroundColor: active ? const Color(0xFF1D7FD1) : appBlue,
            foregroundColor: Colors.white,
            onPressed: onTap,
            child: icon),
        if (count != null && count > 0)
          Positioned(
              right: -4,
              top: -4,
              child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                  decoration: BoxDecoration(color: countCol ?? accRed, borderRadius: BorderRadius.circular(10)),
                  child: Text('$count', style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold)))),
      ]));

  int get _pplCount => s.participants.where((p) => p['left_at'] == null && p['mode'] != 'declined' && jb(s.modeOf(js(p['mode']))['counts'])).length;
  int get _resCount => s.rescuees.where((r) => r['rescued_at'] == null && r['removed'] != 1 && r['removed'] != true).length;

  Widget _buttons() {
    final i = s.inc;
    final btns = <Widget>[
      if (i != null) _fab('Kamerafokus', const Icon(Icons.center_focus_strong), () => setState(() => _camOpen = !_camOpen), active: s.autoView),
      if (i != null) _fab('Einsatzkräfte', const Icon(Icons.groups), () => _togglePanel('people'), count: _pplCount, countCol: const Color(0xFF546E7A), active: _panel == 'people'),
      // ohne Einsatz: Fahrzeuge im selben Fenster (Issue #177)
      if (i == null && vehList(s).isNotEmpty) _fab('Fahrzeuge', const Icon(Icons.directions_car), () => _togglePanel('people'), active: _panel == 'people'),
      if (i != null && s.feat('res')) _fab('Rettlinge', const Text('R', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)), () => _togglePanel('res'), count: _resCount, active: _panel == 'res'),
      if (i != null && s.feat('msg')) _fab('Nachrichten', const Icon(Icons.chat), () => _togglePanel('msgs'), count: s.unread, active: _panel == 'msgs'),
      if (s.vx.on) _fab('Funk', const Icon(Icons.mic), () => _togglePanel('vx'), count: s.vx.unheard(null), active: _panel == 'vx'),
      if ((i != null && s.feat('poi')) || s.places.isNotEmpty)
        _fab(i == null ? 'Feste Standorte' : 'Markierungen', const Icon(Icons.place), () => _togglePanel('pois'), active: _panel == 'pois'),
      if (docBtn(s)) _fab('Dokumente', const Text('📚', style: TextStyle(fontSize: 16)), () => _togglePanel('docs'), count: docAcks(s).isEmpty ? null : docAcks(s).length, active: _panel == 'docs'), // Dokumente (Issue #229)
      if (s.hyBtn) _fab('Messstationen', const Text('💧', style: TextStyle(fontSize: 16)), () => _togglePanel('hyd'), active: _panel == 'hyd'),
      if (i != null && s.feat('rd')) _fab('Flussdistanz', const Icon(Icons.straighten), () => _togglePanel('rd'), active: _panel == 'rd'),
    ];
    final foldN = _fold ? _resCount + s.unread : 0;
    return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.end, children: [
      if (_rot.abs() > .5)
        _fab('Nach Norden ausrichten', Transform.rotate(angle: deg2rad(_rot), child: const Icon(Icons.navigation, color: accRed)), () {
          mc.rotate(0);
          setState(() => _rot = 0);
        }),
      if (btns.length > 1) _fab(_fold ? 'Kartenknöpfe einblenden' : 'Kartenknöpfe ausblenden', Text(_fold ? '«' : '»', style: const TextStyle(fontSize: 18)), () => setState(() {
            _fold = !_fold;
            _camOpen = false;
          }), count: foldN),
      if (!_fold || btns.length <= 1) ...btns,
    ]);
  }

  Widget _camMenu() {
    final a = s.area, parts = a?.parts.where((p) => p.polys.isNotEmpty || p.circles.isNotEmpty).toList() ?? [];
    Widget it(String t, VoidCallback f, {bool on = false}) => ListTile(
        dense: true,
        title: Text(t),
        trailing: on ? const Icon(Icons.check, size: 18) : null,
        onTap: () {
          setState(() => _camOpen = false);
          f();
        });
    return Material(
        elevation: 6,
        borderRadius: BorderRadius.circular(10),
        child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 260),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              if (s.feat('area') && a != null && !a.empty) it('Suchgebiet', () => fitArea()),
              if (parts.length > 1) ...parts.map((p) => it('Suchgebiet «${p.label}»', () => fitArea(p.key))),
              it('Einsatzkräfte', () {
                final pts = [..._actParts.map((p) => llOf(p)!), ..._exts.map((p) => llOf(p)!)];
                if (pts.isEmpty) {
                  s.toast('Keine Einsatzkräfte mit Standort', 'info');
                } else {
                  fitPts(pts);
                }
              }),
              it('Auto-Übersicht', () {
                final on = !s.autoView;
                _follow = null;
                _jfollow = null;
                s.setAuto(on);
                _autoKey = '';
                if (on) _autoFit();
              }, on: s.autoView),
            ])));
  }

  Widget _topBar() {
    final i = s.inc, k = i != null ? s.kindOf(i) : null;
    final t = s.offline
        ? 'Offline · zuletzt verbunden ${s.offAt != null ? fmtHM(s.offAt! / 1000) : '?'}'
        : (i != null ? '${k!.name}: ${js(i['message']).isEmpty ? 'läuft' : js(i['message'])}' : widget.account.label);
    return SafeArea(
        child: Padding(
            padding: const EdgeInsets.all(8),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Column(children: [
                FloatingActionButton.small(heroTag: 'menu', tooltip: trn('Menü'), backgroundColor: appBlue, foregroundColor: Colors.white, onPressed: () => _sk.currentState?.openDrawer(), child: const Icon(Icons.menu)),
                if (s.demo) Padding(padding: const EdgeInsets.only(top: 6), child: DemoBadge(onChanged: _demoChanged)), // Demo-Modus (Issue #74)
                if (sosMay(s)) Padding(padding: const EdgeInsets.only(top: 8), child: SosButton(s: s)), // Notruf (Issue #240)
              ]),
              const SizedBox(width: 8),
              Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                GestureDetector(
                    onTap: () => _sk.currentState?.openDrawer(),
                    child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        decoration: BoxDecoration(
                            color: s.offline ? const Color(0xFF8A6D00) : (k != null ? hexColor(k.color) : appBlue).withValues(alpha: .92), borderRadius: BorderRadius.circular(16)),
                        child: Text(t, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600)))),
                ?_joinBan(),
                ?sosBar(context, s, this),
                ?ccBanner(context, s, this, _panel), // Einsatzkonzepte (Issue #260)
                if (_follow != null || _jfollow != null || s.autoView)
                  Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: InputChip(
                          label: Text(_follow != null
                              ? 'Folgen: ${js(s.participants.where((p) => ji(p['user_id']) == _follow).firstOrNull?['name'])}'
                              : _jfollow != null
                                  ? 'Folgen: ${_jName(_jfollow!)}'
                                  : 'Auto-Übersicht'),
                          onDeleted: _stopFollow)),
                ?wtSelfChip(s), // eigene Wasserzeit (Issue #241)
              ])),
              const SizedBox(width: 8),
              FloatingActionButton.small(heroTag: 'view', tooltip: trn('Ansicht'), backgroundColor: appBlue, foregroundColor: Colors.white, onPressed: _viewBox, child: const Icon(Icons.layers)),
            ])));
  }

  /// Hinweis, solange ein Einsatz läuft, den man sehen darf, aber nicht angenommen hat (Issue #155, joinBan in index.html;
  /// nicht für die Übungsleitung, sie wird nicht alarmiert). Antippen öffnet das Menü mit der Auswahl der Einrückoption.
  Widget? _joinBan() {
    final st = s.st, m = s.myPart;
    if (s.inc == null || st == null || jb(st['blocked']) || s.exLead || s.joined || !s.iModes.any((x) => jb(x['active']))) return null;
    final t = m != null && m['left_at'] != null ? 'Du nimmst nicht mehr an diesem Einsatz teil.' : 'Einsatz noch nicht angenommen.';
    return Padding(
        padding: const EdgeInsets.only(top: 6),
        child: Material(
            color: const Color(0xFFFFD23F),
            elevation: 3,
            borderRadius: BorderRadius.circular(10),
            child: InkWell(
                borderRadius: BorderRadius.circular(10),
                onTap: () {
                  if (_panel != null) openPanel(null);
                  _sk.currentState?.openDrawer();
                },
                child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                    child: Row(children: [
                      const Icon(Icons.warning_amber_rounded, color: Color(0xFF231400), size: 20),
                      const SizedBox(width: 8),
                      Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(t, style: const TextStyle(color: Color(0xFF231400), fontWeight: FontWeight.w600)),
                        const Text('Antippen, um die Einrückoption zu wählen.', style: TextStyle(color: Color(0xFF231400), fontSize: 12)),
                      ])),
                    ])))));
  }

  Widget? _note() {
    if (_pickHint != null) {
      return Material(
          color: const Color(0xFF1D7FD1),
          borderRadius: BorderRadius.circular(10),
          child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 6, 6, 6),
              child: Row(children: [
                Expanded(child: Text(_draw != null ? '$_pickHint (${_drawPts.length} ${_drawLine ? 'Punkte' : 'Eckpunkte'})' : _pickHint!, style: const TextStyle(color: Colors.white))),
                if (_draw != null) ...[
                  IconButton(tooltip: trn('Rückgängig'), color: Colors.white, onPressed: _drawPts.isEmpty ? null : () => setState(() => _drawPts.removeLast()), icon: const Icon(Icons.undo)),
                  IconButton(tooltip: trn('Fertig'), color: Colors.white, onPressed: _finishDraw, icon: const Icon(Icons.check)),
                ],
                IconButton(tooltip: trn('Abbrechen'), color: Colors.white, onPressed: _cancelPick, icon: const Icon(Icons.close)),
              ])));
    }
    final a = s.area;
    if (s.inc == null || a == null || a.info.isEmpty || !s.vis('area')) return null;
    final more = (a.short ?? '').isNotEmpty;
    return GestureDetector(
        onTap: more ? () => setState(() => _noteOpen = !_noteOpen) : null,
        child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
            decoration: BoxDecoration(color: Colors.black.withValues(alpha: .7), borderRadius: BorderRadius.circular(10)),
            child: Text(
                !more ? a.info.join(' ') : (_noteOpen ? '${a.info.join('\n')}\n▴ weniger' : '${a.short} ▸ Details'),
                style: const TextStyle(color: Colors.white, fontSize: 12))));
  }

  Widget? _panelWidget() => switch (_panel) {
        'people' => PeoplePanel(s: s, map: this),
        'msgs' => MsgsPanel(s: s, map: this),
        'res' => ResPanel(s: s, map: this),
        'pois' => PoisPanel(s: s, map: this),
        'rd' => RdPanel(s: s, map: this, rd: rd),
        'docs' => docBtn(s) ? DocsPanel(s: s, map: this) : null,
        'hyd' => s.hyBtn ? HydPanel(s: s, map: this, openPrefs: _openPrefs) : null,
        'vx' => s.vx.on ? VoicePanel(s: s, map: this) : null,
        'cc' => ccLead(s) ? CcPanel(s: s, map: this) : null, // Einsatzkonzepte (Issue #260)
        _ => null,
      };

  /// Einrückoptionen im Alarm-Vollbild: nur für den angezeigten Einsatz, solange man nicht teilnimmt (nicht für die Übungsleitung),
  /// dieselben wie in der Karte «Teilnahme» des Menüs (aktive Optionen der Kategorie des Einsatzes)
  List<J> _alarmModes(AlarmItem a) {
    final id = int.tryParse(RegExp(r'^i:(\d+)$').firstMatch(a.key)?.group(1) ?? '');
    if (id == null || ji(s.inc?['id']) != id || s.joined || s.exLead || jb(s.st?['blocked'])) return const [];
    return s.iModes.where((x) => jb(x['active'])).toList();
  }

  bool _alarmBusy = false;

  /// Direkt aus dem Alarm annehmen: wie _join im Menü, danach quittieren und das Einsatzgebiet zeigen
  /// (Teilen im Hintergrund startet IncStore nach dem Polling selbst, _trackNow)
  Future<void> _alarmJoin(AlarmItem a, J x) async {
    if (_alarmBusy) return;
    final o = s.myInc, i = s.inc;
    if (o != null && i != null && ji(o['id']) != ji(i['id']) &&
        !await confirmDlg(context, 'Du nimmst an «${js(o['kind_name'])}: ${js(o['message'])}» teil. Diesen Einsatz annehmen und den anderen verlassen?', ok: 'Annehmen')) {
      return;
    }
    setState(() => _alarmBusy = true);
    final r = await s.act('incident/join', {'mode': x['code']});
    if (!mounted) return;
    setState(() => _alarmBusy = false);
    if (r == null) return; // Fehler: Hinweis kam von act, der Alarm bleibt
    if (s.alarm?.key == a.key) await s.ackAlarm();
    if (mounted) focusArea();
  }

  /// Notruf im Alarm-Vollbild (Issue #240): Distanz, Zeigen und Navigation zur auslösenden Person
  List<Widget> _sosAlarm(AlarmItem a) {
    final id = int.tryParse(RegExp(r'^x:(\d+)$').firstMatch(a.key)?.group(1) ?? ''), x = id == null ? null : sosById(s, id), p = x == null ? null : sosPos(x);
    if (x == null) return const [];
    final d = sosDist(s, x), st = OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white, width: 1.5));
    return [
      const SizedBox(height: 12),
      Text([sosAgo(s, x), if (d.isNotEmpty) '$d entfernt', if (p == null) 'ohne Standort'].join(' · '), textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 18)),
      if (p != null) ...[
        const SizedBox(height: 16),
        Wrap(alignment: WrapAlignment.center, spacing: 10, runSpacing: 10, children: [
          OutlinedButton(
              style: st,
              onPressed: () async {
                await s.ackAlarm();
                centerOn(p, zoom: 16);
              },
              child: const Text('Quittieren und zeigen')),
          if (s.feat('nav'))
            OutlinedButton(
                style: st,
                onPressed: () async {
                  await s.ackAlarm();
                  await navGo(s, p.latitude, p.longitude, 'SOS ${js(x['name'])}');
                },
                child: const Text('🧭 Navigieren')),
        ]),
      ],
    ];
  }

  Widget _alarm(AlarmItem a) {
    final ms = _alarmModes(a);
    final fill = FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: Colors.black, padding: const EdgeInsets.symmetric(vertical: 16));
    return Positioned.fill(
        child: Material(
            color: a.lvl == 'high' ? const Color(0xF0E65100) : const Color(0xF0B71C1C), // rot, nur «hoch» orange (Issue #226: alle Stufen)
            child: SafeArea(
                child: LayoutBuilder(
                    builder: (c, bc) => SingleChildScrollView(
                        padding: const EdgeInsets.all(24),
                        child: ConstrainedBox(
                            constraints: BoxConstraints(minHeight: math.max(0, bc.maxHeight - 48)),
                            child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                              const Icon(Icons.notifications_active, size: 72, color: Colors.white),
                              const SizedBox(height: 16),
                              Text(a.title, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.bold)),
                              const SizedBox(height: 12),
                              Text(a.body, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 20)),
                              const SizedBox(height: 8),
                              Text(widget.account.label, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white70)),
                              ..._sosAlarm(a),
                              const SizedBox(height: 32),
                              // Annehmen direkt im Alarm: eine Taste je Einrückoption
                              for (final x in ms) ...[
                                FilledButton(
                                    style: fill,
                                    onPressed: _alarmBusy ? null : () => _alarmJoin(a, x),
                                    child: Text('Annehmen: ${js(x['name'])}${jb(x['share_location']) ? '' : ' (ohne Standort)'}',
                                        textAlign: TextAlign.center, style: const TextStyle(fontSize: 18))),
                                const SizedBox(height: 10),
                              ],
                              if (ms.isNotEmpty) const SizedBox(height: 8),
                              ms.isEmpty
                                  ? FilledButton(
                                      style: fill.copyWith(padding: const WidgetStatePropertyAll(EdgeInsets.symmetric(vertical: 18))),
                                      onPressed: () async {
                                        await s.ackAlarm();
                                        if (s.alarm == null && a.key.startsWith('i:')) _sk.currentState?.openDrawer();
                                      },
                                      child: const Text('Quittieren', style: TextStyle(fontSize: 20)))
                                  : OutlinedButton(
                                      style: OutlinedButton.styleFrom(
                                          foregroundColor: Colors.white, side: const BorderSide(color: Colors.white, width: 1.5), padding: const EdgeInsets.symmetric(vertical: 16)),
                                      onPressed: _alarmBusy
                                          ? null
                                          : () async {
                                              await s.ackAlarm();
                                              if (s.alarm == null) _sk.currentState?.openDrawer();
                                            },
                                      child: const Text('Nur quittieren', style: TextStyle(fontSize: 18))),
                            ])))))));
  }

  void _openPrefs() {
    closeMenu();
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => PrefsPage(s: s, onLogout: () => _logout(byServer: false))));
  }

  @override
  Widget build(BuildContext context) {
    if (s.mustChange) return _MustChange(s: s, onLogout: () => _logout(byServer: false));
    final w = MediaQuery.of(context).size.width, narrow = w < 760;
    final pw = _panelWidget(), note = _note();
    final prov = s.prov;
    return PopScope(
        canPop: _panel == null && !_picking,
        onPopInvokedWithResult: (did, _) {
          if (did) return;
          if (_picking) {
            _cancelPick();
          } else {
            setState(() => _panel = null);
          }
        },
        child: Scaffold(
            key: _sk,
            drawer: Drawer(
                width: math.min(w * .92, 440),
                child: !s.ready
                    ? const Center(child: CircularProgressIndicator())
                    : IncMenu(s: s, map: this, openPrefs: _openPrefs, plsPick: (c, {res}) => plsPick(c, s, this, res: res))),
            body: Stack(children: [
              FlutterMap(
                  mapController: mc,
                  options: MapOptions(
                      initialCenter: const LatLng(46.8, 8.2),
                      initialZoom: 8,
                      maxZoom: 19,
                      interactionOptions: const InteractionOptions(flags: InteractiveFlag.all),
                      onTap: (_, p) => _onTap(p),
                      onMapReady: () {
                        _mapReady = true;
                        _onStore();
                      },
                      onMapEvent: (e) {
                        if (e is MapEventNonRotatedSizeChange && _fitLater != null && _camOk) {
                          final p = _fitLater!;
                          _fitLater = null;
                          WidgetsBinding.instance.addPostFrameCallback((_) {
                            if (mounted) _fitRaw(p);
                          });
                        }
                        if (e is MapEventRotate || e is MapEventRotateEnd) setState(() => _rot = mc.camera.rotation);
                        if (e is MapEventMoveEnd || e is MapEventFlingAnimationEnd || e is MapEventDoubleTapZoomEnd || e is MapEventScrollWheelZoom) _geoSync();
                        // Von Hand verschoben, gezoomt oder gedreht (Issue #225): flutter_map meldet den Beginn mit dragStart bzw.
                        // multiFingerGestureStart, nicht mit onDrag/onMultiFinger; die frühere Prüfung griff deshalb nie, und
                        // Einsatzgebiet, Startansicht und Folgen setzten die Karte bei jedem Polling zurück.
                        if (_handSrc.contains(e.source) && e is! MapEventMoveEnd && e is! MapEventFlingAnimationEnd && e is! MapEventDoubleTapZoomEnd) {
                          if (!_homeBusy) _homeDone = true;
                          _areaFocus = null;
                          _fitLater = null;
                          if (!_autoBusy) _stopFollow();
                        }
                      }),
                  children: [
                    // Grundkarte (Issue #106), nur in ihrer Abdeckung
                    TileLayer(
                        key: ValueKey('base_${prov.k}'),
                        urlTemplate: prov.url,
                        subdomains: prov.sub.isEmpty ? const ['a', 'b', 'c'] : prov.sub,
                        tileBounds: prov.bounds,
                        userAgentPackageName: 'ch.swiftwaterrescue.app',
                        maxNativeZoom: prov.nat,
                        maxZoom: 19),
                    ..._layers(context),
                    RichAttributionWidget(attributions: [TextSourceAttribution(prov.attrText), if (_airOn && _air?['src'] is Map) TextSourceAttribution(js(jm(_air!['src'])['name']))]),
                  ]),
              _topBar(),
              if (!s.ready && s.fatal == null) const Center(child: CircularProgressIndicator()),
              if (s.fatal != null && s.st == null)
                Center(
                    child: Card(
                        child: Padding(
                            padding: const EdgeInsets.all(16),
                            child: Column(mainAxisSize: MainAxisSize.min, children: [
                              Text('Verbindung zu ${widget.account.label} fehlgeschlagen'),
                              Mut(s.fatal!),
                              const SizedBox(height: 8),
                              FilledButton(onPressed: s.boot, child: const Text('Erneut versuchen')),
                            ])))),
              if (!(narrow && pw != null))
                Positioned(
                    right: (pw != null && !narrow) ? 412 : 10,
                    bottom: 24,
                    child: SafeArea(
                        child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                      if (_camOpen) Padding(padding: const EdgeInsets.only(right: 8), child: _camMenu()),
                      _buttons(),
                    ]))),
              // Hinweis zum Suchgebiet unten links; die Sprechtaste (Funk, Issue #113) steht links darüber, der Hinweis bleibt an seinem Platz
              if (note != null || (pw == null && voiceFab(context, s.vx) != null))
                Positioned(
                    left: 10,
                    right: (pw != null && !narrow) ? 412 : 70,
                    bottom: 24,
                    child: SafeArea(
                        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
                      if (pw == null && voiceFab(context, s.vx) != null) ...[voiceFab(context, s.vx)!, const SizedBox(height: 8)],
                      if (note != null) Align(alignment: Alignment.bottomLeft, child: note),
                    ]))),
              if (pw != null)
                Positioned(
                    right: 0,
                    top: 0,
                    bottom: 0,
                    width: narrow ? w : 400,
                    child: Material(elevation: 8, child: SafeArea(left: false, child: pw))),
              if (voiceBar(context, s.vx) != null && !(narrow && pw != null))
                Positioned(left: 10, right: (pw != null && !narrow) ? 412 : 10, top: 0, child: SafeArea(child: Padding(padding: const EdgeInsets.only(top: 64), child: Align(alignment: Alignment.topCenter, child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 520), child: voiceBar(context, s.vx)))))),
              if (s.alarm != null) _alarm(s.alarm!),
            ])));
  }
}

/// Erst ein eigenes Passwort setzen (must_change, serverseitig erzwungen)
class _MustChange extends StatefulWidget {
  const _MustChange({required this.s, required this.onLogout});
  final IncStore s;
  final Future<void> Function() onLogout;
  @override
  State<_MustChange> createState() => _MustChangeState();
}

class _MustChangeState extends State<_MustChange> {
  final _old = TextEditingController(), _n1 = TextEditingController(), _n2 = TextEditingController();
  bool _busy = false;

  Future<void> _save() async {
    if (_n1.text.isEmpty || _n1.text != _n2.text) {
      widget.s.toast('Die neuen Passwörter stimmen nicht überein', 'err');
      return;
    }
    setState(() => _busy = true);
    try {
      await widget.s.api.call('me/password', body: {'old': _old.text, 'new': _n1.text});
      widget.s.mustChange = false;
      widget.s.toast('Passwort geändert');
      await widget.s.boot();
    } catch (e) {
      widget.s.fail(e);
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(title: const Text('Eigenes Passwort setzen')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Text(widget.s.pwWeak ? 'Dein Passwort erfüllt die Mindestanforderungen nicht mehr. Bitte vergib jetzt ein neues Passwort.' : 'Bitte setze zuerst ein eigenes Passwort.'),
        const Text('Mindestens 10 Zeichen, nicht der Benutzername und kein häufiges Passwort.'),
        TextField(controller: _old, obscureText: true, decoration: InputDecoration(labelText: trn('Aktuelles Passwort'))),
        TextField(controller: _n1, obscureText: true, decoration: InputDecoration(labelText: trn('Neues Passwort'))),
        TextField(controller: _n2, obscureText: true, decoration: InputDecoration(labelText: trn('Neues Passwort wiederholen'))),
        const SizedBox(height: 16),
        FilledButton(onPressed: _busy ? null : _save, child: const Text('Speichern')),
        TextButton(onPressed: widget.onLogout, child: const Text('Abmelden')),
      ]));
}
