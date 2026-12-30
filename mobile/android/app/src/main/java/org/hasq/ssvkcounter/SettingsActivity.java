package org.hasq.ssvkcounter;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Build;
import android.os.Bundle;
import android.provider.Settings;
import android.text.InputType;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.RadioButton;
import android.widget.RadioGroup;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import java.util.List;
import java.util.concurrent.Executors;

/**
 * App settings: which server the counter opens (Test / Production / custom — switch any time),
 * the page it starts on, and this tablet's receipt printer (on the Wi-Fi network, found by a
 * quick scan, or a Bluetooth printer paired in Android's settings), plus a test print.
 * Built in code rather than XML layouts so the whole screen reads top to bottom in one file.
 */
public class SettingsActivity extends Activity {

    private static final int REQ_BT = 7;

    private RadioGroup serverGroup;
    private RadioButton rTest, rProd, rCustom;
    private EditText customUrl, startPath;
    private long loadedSavedAt;
    private RadioGroup printerGroup;
    private RadioButton pNone, pNetwork, pBluetooth;
    private LinearLayout networkBox, bluetoothBox, foundList, pairedList;
    private EditText ipField, portField;
    private TextView scanStatus;
    private Button scanBtn;
    private RadioGroup widthGroup;
    private RadioButton w80, w58;
    private CheckBox keepAwake, fullscreen, pinApp;
    private String btAddress = "", btName = "";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        loadedSavedAt = AppPrefs.savedAt(this);
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(getColor(R.color.page));
        scroll.setFillViewport(true);
        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setPadding(dp(20), dp(16), dp(20), dp(24));
        scroll.addView(page);
        setContentView(scroll);
        // Readable width on a big tablet: centre the form instead of stretching it edge to edge.
        scroll.addOnLayoutChangeListener((v, l, t, r, b, ol, ot, or, ob) -> {
            int side = Math.max(dp(20), (v.getWidth() - dp(760)) / 2);
            if (page.getPaddingLeft() != side) {
                page.setPadding(side, dp(16), side, dp(24));
            }
        });
        MainActivity.applyInsets(scroll);

        // Header
        LinearLayout head = new LinearLayout(this);
        head.setGravity(Gravity.CENTER_VERTICAL);
        ImageView logo = new ImageView(this);
        logo.setImageResource(R.drawable.logo);
        head.addView(logo, new LinearLayout.LayoutParams(dp(44), dp(52)));
        LinearLayout titles = new LinearLayout(this);
        titles.setOrientation(LinearLayout.VERTICAL);
        titles.setPadding(dp(12), 0, 0, 0);
        titles.addView(text("App settings", 22, true, R.color.ink));
        titles.addView(text(getString(R.string.app_name) + " · version " + BuildConfigCompat.versionName(this), 13, false, R.color.muted));
        head.addView(titles);
        page.addView(head);

        AppPrefs.PrinterConfig printer = AppPrefs.printer(this);
        btAddress = printer.btAddress;
        btName = printer.btName;

        // ── Server ──
        LinearLayout server = card(page, "Server", "Which system this counter opens. You can switch between Test and Production at any time.");
        serverGroup = new RadioGroup(this);
        rTest = radio(serverGroup, "Test — test.hasq.org");
        rProd = radio(serverGroup, "Production — hasq.org");
        rCustom = radio(serverGroup, "Other address");
        server.addView(serverGroup);
        customUrl = field(server, "Other address (https://…)", AppPrefs.customUrl(this), InputType.TYPE_TEXT_VARIATION_URI);
        startPath = field(server, "Start page", AppPrefs.startPath(this), InputType.TYPE_TEXT_VARIATION_URI);
        startPath.setHint("/admin/events/kumbabishekam-2027/pos  (tickets: /admin/tickets/pos)");
        String s = AppPrefs.server(this);
        (AppPrefs.SERVER_PROD.equals(s) ? rProd : AppPrefs.SERVER_CUSTOM.equals(s) ? rCustom : rTest).setChecked(true);
        serverGroup.setOnCheckedChangeListener((g, id) -> refreshVisibility());

        // ── Printer ──
        LinearLayout pr = card(page, "Receipt printer", "Epson TM thermal printers work on Wi-Fi (same network as this tablet) or Bluetooth.");
        printerGroup = new RadioGroup(this);
        pNone = radio(printerGroup, "No printer");
        pNetwork = radio(printerGroup, "Wi-Fi / network printer");
        pBluetooth = radio(printerGroup, "Bluetooth printer");
        pr.addView(printerGroup);

        networkBox = new LinearLayout(this);
        networkBox.setOrientation(LinearLayout.VERTICAL);
        LinearLayout ipRow = new LinearLayout(this);
        ipField = field(ipRow, "Printer IP address", printer.ip, InputType.TYPE_CLASS_PHONE);
        LinearLayout.LayoutParams ipLp = (LinearLayout.LayoutParams) ((View) ipField.getParent()).getLayoutParams();
        ipLp.width = 0;
        ipLp.weight = 3;
        portField = field(ipRow, "Port", String.valueOf(printer.port), InputType.TYPE_CLASS_NUMBER);
        LinearLayout.LayoutParams portLp = (LinearLayout.LayoutParams) ((View) portField.getParent()).getLayoutParams();
        portLp.width = 0;
        portLp.weight = 1;
        portLp.leftMargin = dp(10);
        networkBox.addView(ipRow);
        scanBtn = button(networkBox, "Find printers on this Wi-Fi", false);
        scanBtn.setOnClickListener(v -> scan());
        scanStatus = text("", 13, false, R.color.muted);
        networkBox.addView(scanStatus);
        foundList = new LinearLayout(this);
        foundList.setOrientation(LinearLayout.VERTICAL);
        networkBox.addView(foundList);
        pr.addView(networkBox);

        bluetoothBox = new LinearLayout(this);
        bluetoothBox.setOrientation(LinearLayout.VERTICAL);
        bluetoothBox.addView(text("Paired printers — tap one to use it:", 13, false, R.color.muted));
        pairedList = new LinearLayout(this);
        pairedList.setOrientation(LinearLayout.VERTICAL);
        bluetoothBox.addView(pairedList);
        LinearLayout btRow = new LinearLayout(this);
        Button pair = button(btRow, "Pair a new printer", false);
        pair.setOnClickListener(v -> openTabletSetting(Settings.ACTION_BLUETOOTH_SETTINGS));
        Button refresh = button(btRow, "Refresh list", false);
        ((LinearLayout.LayoutParams) refresh.getLayoutParams()).leftMargin = dp(10);
        refresh.setOnClickListener(v -> loadPaired());
        bluetoothBox.addView(btRow);
        bluetoothBox.addView(text("To pair: turn the printer on, hold its Bluetooth/pairing button, tap \"Pair a new printer\" and choose it (Epson's PIN is usually 0000). Then come back and tap Refresh list.", 12, false, R.color.muted));
        pr.addView(bluetoothBox);

        pr.addView(text("Paper width", 14, true, R.color.ink));
        widthGroup = new RadioGroup(this);
        widthGroup.setOrientation(RadioGroup.HORIZONTAL);
        w80 = radio(widthGroup, "80 mm (48 characters)");
        w58 = radio(widthGroup, "58 mm (32 characters)");
        pr.addView(widthGroup);
        (printer.width == 32 ? w58 : w80).setChecked(true);

        Button test = button(pr, "Print a test page", false);
        test.setOnClickListener(v -> testPrint());

        String pt = printer.type;
        (AppPrefs.PRINTER_NETWORK.equals(pt) ? pNetwork : AppPrefs.PRINTER_BLUETOOTH.equals(pt) ? pBluetooth : pNone).setChecked(true);
        printerGroup.setOnCheckedChangeListener((g, id) -> {
            refreshVisibility();
            if (id == pBluetooth.getId()) {
                loadPaired();
            }
        });

        // ── Display ──
        LinearLayout disp = card(page, "Display", null);
        keepAwake = check(disp, "Keep the screen on while the app is open", AppPrefs.keepAwake(this));
        fullscreen = check(disp, "Full screen (hide the status and navigation bars — swipe from the edge to show them)", AppPrefs.fullscreen(this));
        pinApp = check(disp, "Lock this tablet to the counter (screen pinning). Android asks to confirm the first time. To leave: untick this here, or hold Back and Overview together.", AppPrefs.pinApp(this));

        // ── Tablet settings ──
        // The tablet's own settings, reachable without leaving the counter: the lock (screen
        // pinning) is lifted while one is open and comes back when the counter is shown again.
        LinearLayout tab = card(page, "Tablet settings", "Wi-Fi, keyboard and other settings of this tablet.");
        String[][] tabletSettings = {
            {"Wi-Fi", Settings.ACTION_WIFI_SETTINGS},
            {"Bluetooth", Settings.ACTION_BLUETOOTH_SETTINGS},
            {"Keyboard", Settings.ACTION_INPUT_METHOD_SETTINGS},
            {"Display & brightness", Settings.ACTION_DISPLAY_SETTINGS},
            {"Sound", Settings.ACTION_SOUND_SETTINGS},
            {"Date & time", Settings.ACTION_DATE_SETTINGS},
            {"All settings", Settings.ACTION_SETTINGS},
            {"Tablet apps", "ssvk.TABLET_APPS"},
        };
        LinearLayout row = null;
        for (int i = 0; i < tabletSettings.length; i++) {
            if (i % 3 == 0) {
                row = new LinearLayout(this);
                row.setPadding(0, dp(6), 0, 0);
                tab.addView(row);
            }
            final String action = tabletSettings[i][1];
            Button b = button(row, tabletSettings[i][0], false);
            if (i % 3 != 0) { ((LinearLayout.LayoutParams) b.getLayoutParams()).leftMargin = dp(10); }
            b.setOnClickListener(v -> openTabletSetting(action));
        }

        // ── Actions ──
        LinearLayout actions = new LinearLayout(this);
        actions.setPadding(0, dp(16), 0, 0);
        if (AppPrefs.isConfigured(this)) {
            Button cancel = button(actions, "Cancel", false);
            cancel.setOnClickListener(v -> finish());
            ((LinearLayout.LayoutParams) cancel.getLayoutParams()).rightMargin = dp(10);
        }
        Button save = button(actions, "Save", true);
        save.setOnClickListener(v -> save());
        page.addView(actions);

        refreshVisibility();
        if (pBluetooth.isChecked()) {
            loadPaired();
        }
    }

    private void refreshVisibility() {
        ((View) customUrl.getParent()).setVisibility(rCustom.isChecked() ? View.VISIBLE : View.GONE);
        networkBox.setVisibility(pNetwork.isChecked() ? View.VISIBLE : View.GONE);
        bluetoothBox.setVisibility(pBluetooth.isChecked() ? View.VISIBLE : View.GONE);
    }

    private AppPrefs.PrinterConfig formPrinter() {
        AppPrefs.PrinterConfig c = new AppPrefs.PrinterConfig();
        c.type = pNetwork.isChecked() ? AppPrefs.PRINTER_NETWORK : pBluetooth.isChecked() ? AppPrefs.PRINTER_BLUETOOTH : AppPrefs.PRINTER_NONE;
        c.ip = ipField.getText().toString().trim();
        try {
            c.port = Integer.parseInt(portField.getText().toString().trim());
        } catch (NumberFormatException e) {
            c.port = 9100;
        }
        c.btAddress = btAddress;
        c.btName = btName;
        c.width = w58.isChecked() ? 32 : 48;
        return c;
    }

    private void save() {
        String server = rProd.isChecked() ? AppPrefs.SERVER_PROD : rCustom.isChecked() ? AppPrefs.SERVER_CUSTOM : AppPrefs.SERVER_TEST;
        if (rCustom.isChecked() && AppPrefs.normaliseUrl(customUrl.getText().toString()) == null) {
            customUrl.setError("Enter an https:// address");
            return;
        }
        AppPrefs.PrinterConfig printer = formPrinter();
        if (!AppPrefs.PRINTER_NONE.equals(printer.type) && !printer.isSet()) {
            toast(pNetwork.isChecked() ? "Enter the printer's IP address, or choose No printer." : "Choose a paired Bluetooth printer, or choose No printer.");
            return;
        }
        Runnable doSave = () -> {
            AppPrefs.save(this, server, customUrl.getText().toString(), startPath.getText().toString(), printer,
                keepAwake.isChecked(), fullscreen.isChecked(), pinApp.isChecked());
            setResult(RESULT_OK);
            finish();
        };
        boolean switchingToProd = AppPrefs.SERVER_PROD.equals(server) && AppPrefs.isConfigured(this)
            && !AppPrefs.SERVER_PROD.equals(AppPrefs.server(this));
        if (switchingToProd) {
            new AlertDialog.Builder(this)
                .setTitle("Switch to Production?")
                .setMessage("Sales taken from now on are real and go to hasq.org.")
                .setPositiveButton("Switch", (d, w) -> doSave.run())
                .setNegativeButton("Cancel", null)
                .show();
        } else {
            doSave.run();
        }
    }

    // ── Printer actions ─────────────────────────────────────────────────────────────────

    private void testPrint() {
        AppPrefs.PrinterConfig c = formPrinter();
        if (!c.isSet()) {
            toast("Choose a printer first.");
            return;
        }
        toast("Printing a test page…");
        Executors.newSingleThreadExecutor().execute(() -> {
            String msg;
            try {
                ReceiptPrinter.send(this, c, ReceiptPrinter.testPage(c));
                msg = "Test page sent to " + c.describe() + ".";
            } catch (Exception e) {
                msg = e.getMessage();
            }
            String m = msg;
            runOnUiThread(() -> new AlertDialog.Builder(this).setTitle("Test print").setMessage(m).setPositiveButton("OK", null).show());
        });
    }

    private void scan() {
        int port;
        try {
            port = Integer.parseInt(portField.getText().toString().trim());
        } catch (NumberFormatException e) {
            port = 9100;
        }
        final int p = port;
        scanBtn.setEnabled(false);
        foundList.removeAllViews();
        scanStatus.setText("Searching this Wi-Fi for printers… (about 10 seconds)");
        Executors.newSingleThreadExecutor().execute(() -> {
            List<String> found;
            try {
                found = ReceiptPrinter.scan(this, p);
            } catch (InterruptedException e) {
                found = java.util.Collections.emptyList();
            }
            List<String> f = found;
            runOnUiThread(() -> {
                scanBtn.setEnabled(true);
                if (ReceiptPrinter.localAddress(this) == null) {
                    scanStatus.setText("This tablet isn't connected to a network.");
                    return;
                }
                scanStatus.setText(f.isEmpty()
                    ? "No printers found. Check the printer is on and on the same Wi-Fi, or type its IP address (hold the printer's Feed button while turning it on to print its network settings)."
                    : "Found " + f.size() + " — tap one to use it:");
                for (String ip : f) {
                    Button b = button(foundList, ip + " (port " + p + ")", false);
                    b.setOnClickListener(v -> {
                        ipField.setText(ip);
                        portField.setText(String.valueOf(p));
                        toast("Using " + ip);
                    });
                }
            });
        });
    }

    private void loadPaired() {
        pairedList.removeAllViews();
        if (Build.VERSION.SDK_INT >= 31 && !ReceiptPrinter.hasBluetoothPermission(this)) {
            requestPermissions(new String[]{Manifest.permission.BLUETOOTH_CONNECT}, REQ_BT);
            return;
        }
        if (ReceiptPrinter.adapter(this) == null) {
            pairedList.addView(text("This tablet has no Bluetooth.", 13, false, R.color.muted));
            return;
        }
        if (!ReceiptPrinter.adapter(this).isEnabled()) {
            pairedList.addView(text("Bluetooth is off — turn it on, then tap Refresh list.", 13, false, R.color.muted));
            return;
        }
        List<String[]> devices = ReceiptPrinter.pairedDevices(this);
        if (devices.isEmpty()) {
            pairedList.addView(text("Nothing paired yet.", 13, false, R.color.muted));
        }
        RadioGroup g = new RadioGroup(this);
        for (String[] d : devices) {
            RadioButton r = radio(g, d[0] + "  ·  " + d[1]);
            if (d[1].equals(btAddress)) {
                r.setChecked(true);
            }
            r.setOnClickListener(v -> { btAddress = d[1]; btName = d[0]; });
        }
        pairedList.addView(g);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        if (requestCode == REQ_BT) {
            if (ReceiptPrinter.hasBluetoothPermission(this)) {
                loadPaired();
            } else {
                pairedList.removeAllViews();
                pairedList.addView(text("Bluetooth permission is needed to use a Bluetooth printer.", 13, false, R.color.muted));
            }
        }
    }

    /** Opens one of the tablet's own settings screens. Screen pinning blocks other apps, so the
     *  lock is lifted first; the counter pins itself again when it's back in view. */
    private void openTabletSetting(String action) {
        try { stopLockTask(); } catch (RuntimeException ignored) { }
        if ("ssvk.TABLET_APPS".equals(action)) {
            openTabletHome();
            return;
        }
        try {
            startActivity(new Intent(action));
        } catch (RuntimeException e) {
            try { startActivity(new Intent(Settings.ACTION_SETTINGS)); } catch (RuntimeException ignored) { toast("This setting isn't available on this tablet."); }
        }
    }

    /** The tablet's normal home screen (its app drawer), for Chrome and the other apps — even when
     *  this counter app has been made the Home screen. */
    private void openTabletHome() {
        Intent home = new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME);
        for (android.content.pm.ResolveInfo ri : getPackageManager().queryIntentActivities(home, 0)) {
            if (ri.activityInfo != null && !getPackageName().equals(ri.activityInfo.packageName)) {
                Intent i = new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME)
                    .setClassName(ri.activityInfo.packageName, ri.activityInfo.name)
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
                try { startActivity(i); return; } catch (RuntimeException ignored) { }
            }
        }
        toast("No other home screen on this tablet.");
    }

    @Override
    protected void onResume() {
        super.onResume();
        // Settings were saved since this screen was built (e.g. it was left open underneath):
        // reload the current values, so saving it can't put old ones back.
        if (AppPrefs.savedAt(this) != loadedSavedAt) {
            recreate();
            return;
        }
        if (pBluetooth != null && pBluetooth.isChecked() && ReceiptPrinter.hasBluetoothPermission(this)) {
            loadPaired(); // back from Android's Bluetooth settings after pairing
        }
    }

    // ── Small UI helpers ────────────────────────────────────────────────────────────────

    private int dp(int v) {
        return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics());
    }

    private TextView text(String s, int sp, boolean bold, int color) {
        TextView t = new TextView(this);
        t.setText(s);
        t.setTextSize(sp);
        t.setTextColor(getColor(color));
        if (bold) {
            t.setTypeface(Typeface.DEFAULT_BOLD);
        }
        t.setPadding(0, dp(4), 0, dp(4));
        return t;
    }

    private LinearLayout card(LinearLayout parent, String title, String help) {
        LinearLayout c = new LinearLayout(this);
        c.setOrientation(LinearLayout.VERTICAL);
        c.setPadding(dp(18), dp(14), dp(18), dp(16));
        GradientDrawable bg = new GradientDrawable();
        bg.setColor(Color.WHITE);
        bg.setCornerRadius(dp(14));
        bg.setStroke(dp(1), getColor(R.color.line));
        c.setBackground(bg);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(14);
        parent.addView(c, lp);
        c.addView(text(title, 17, true, R.color.ink));
        if (help != null) {
            c.addView(text(help, 13, false, R.color.muted));
        }
        return c;
    }

    private RadioButton radio(RadioGroup g, String label) {
        RadioButton r = new RadioButton(this);
        r.setId(View.generateViewId());
        r.setText(label);
        r.setTextSize(15);
        r.setTextColor(getColor(R.color.ink));
        r.setMinHeight(dp(44));
        g.addView(r);
        return r;
    }

    /** A labelled text box: the label sits above it, so it stays visible once there's a value. */
    private EditText field(LinearLayout parent, String label, String value, int type) {
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);
        wrap.setPadding(0, dp(6), 0, 0);
        wrap.addView(text(label, 13, true, R.color.muted));
        EditText e = new EditText(this);
        e.setText(value);
        e.setSingleLine(true);
        e.setInputType(InputType.TYPE_CLASS_TEXT | type);
        if (type == InputType.TYPE_CLASS_NUMBER || type == InputType.TYPE_CLASS_PHONE) {
            e.setInputType(type);
        }
        e.setTextSize(15);
        wrap.addView(e, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        parent.addView(wrap, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        return e;
    }

    private Button button(LinearLayout parent, String label, boolean primary) {
        Button b = new Button(this);
        b.setText(label);
        b.setAllCaps(false);
        b.setTextSize(15);
        GradientDrawable bg = new GradientDrawable();
        bg.setCornerRadius(dp(10));
        if (primary) {
            bg.setColor(getColor(R.color.green));
            b.setTextColor(Color.WHITE);
        } else {
            bg.setColor(Color.WHITE);
            bg.setStroke(dp(1), getColor(R.color.line));
            b.setTextColor(getColor(R.color.ink));
        }
        b.setBackground(bg);
        b.setMinHeight(dp(46));
        LinearLayout.LayoutParams lp = parent.getOrientation() == LinearLayout.HORIZONTAL
            ? new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1)
            : new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(8);
        parent.addView(b, lp);
        return b;
    }

    private CheckBox check(LinearLayout parent, String label, boolean on) {
        CheckBox c = new CheckBox(this);
        c.setText(label);
        c.setTextSize(15);
        c.setTextColor(getColor(R.color.ink));
        c.setChecked(on);
        c.setMinHeight(dp(44));
        parent.addView(c);
        return c;
    }

    private void toast(String s) {
        Toast.makeText(this, s, Toast.LENGTH_LONG).show();
    }
}
