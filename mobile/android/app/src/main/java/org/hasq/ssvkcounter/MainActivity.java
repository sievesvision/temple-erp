package org.hasq.ssvkcounter;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.app.Dialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Bitmap;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Message;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.Window;
import android.view.WindowInsets;
import android.view.WindowInsetsController;
import android.view.WindowManager;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.PermissionRequest;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.window.OnBackInvokedDispatcher;

import org.json.JSONObject;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * The counter itself: the web POS full screen in a WebView, plus a small bridge
 * (window.SsvkNative) that public/js/print-agent.js uses to print receipts on this tablet's
 * printer instead of the Windows Print Agent. The bridge only answers pages on the app's own
 * servers (AppPrefs.allowedHosts()); links anywhere else open in the normal browser.
 */
public class MainActivity extends Activity {

    private static final int REQ_SETTINGS = 1;
    private static final int REQ_CAMERA = 2;
    /** A page's camera request (ticket check-in scanner) waiting on Android's camera permission. */
    private PermissionRequest pendingCamera;

    private FrameLayout root;
    private WebView web;
    private ProgressBar progress;
    private volatile String currentHost = "";
    private String loadedFor = "";
    // Set when (re)starting on a server, so the back history from before (e.g. the other
    // server) is dropped once the new start page has loaded.
    private boolean clearHistoryOnNextLoad = false;
    private final ExecutorService printQueue = Executors.newSingleThreadExecutor();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        root = new FrameLayout(this);
        root.setBackgroundColor(getColor(R.color.navy));
        web = new WebView(this);
        root.addView(web, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progress.setIndeterminate(true);
        progress.setVisibility(View.GONE);
        root.addView(progress, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 12, Gravity.TOP));
        setContentView(root);
        applyInsets(root);

        configure(web);
        web.addJavascriptInterface(new Bridge(), "SsvkNative");
        web.setWebViewClient(new Client(true));
        web.setWebChromeClient(new Chrome());

        if (Build.VERSION.SDK_INT >= 33) {
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(OnBackInvokedDispatcher.PRIORITY_DEFAULT, this::handleBack);
        }

        if (!AppPrefs.isConfigured(this)) {
            openSettings();
        } else if (savedInstanceState != null) {
            web.restoreState(savedInstanceState);
            loadedFor = AppPrefs.baseUrl(this);
        } else {
            loadStart();
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        // Back from somewhere else (the tablet home, another app): pin again if the lock is on.
        if (!isPinned()) { pinAsked = false; }
        applyDisplayPrefs();
        // Server changed in settings → start again on the new server.
        if (AppPrefs.isConfigured(this) && !AppPrefs.baseUrl(this).equals(loadedFor)) {
            loadStart();
        }
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush(); // keep the login and register pairing
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        web.saveState(outState);
    }

    @Override
    protected void onDestroy() {
        printQueue.shutdown();
        super.onDestroy();
    }

    @SuppressWarnings("deprecation")
    @Override
    public void onBackPressed() {
        handleBack(); // Android 12 and older; 13+ uses the callback registered in onCreate
    }

    private void handleBack() {
        if (web.canGoBack()) {
            web.goBack();
        } else {
            showMenu();
        }
    }

    private void loadStart() {
        loadedFor = AppPrefs.baseUrl(this);
        clearHistoryOnNextLoad = true;
        web.loadUrl(AppPrefs.startUrl(this));
    }

    private void openSettings() {
        pinAsked = false; // ask again after the settings change
        Intent i = new Intent(this, SettingsActivity.class).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivityForResult(i, REQ_SETTINGS);
    }

    /** Grants a page the camera only (never the microphone), and only on our own server. */
    private void handleCameraRequest(PermissionRequest request) {
        boolean wantsVideo = false;
        for (String r : request.getResources()) {
            if (PermissionRequest.RESOURCE_VIDEO_CAPTURE.equals(r)) { wantsVideo = true; }
        }
        if (!wantsVideo || !isAllowed(request.getOrigin())) {
            request.deny();
            return;
        }
        if (checkSelfPermission(android.Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            request.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE});
            return;
        }
        if (pendingCamera != null) { pendingCamera.deny(); }
        pendingCamera = request;
        requestPermissions(new String[]{android.Manifest.permission.CAMERA}, REQ_CAMERA);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(requestCode, permissions, results);
        if (requestCode != REQ_CAMERA || pendingCamera == null) { return; }
        PermissionRequest request = pendingCamera;
        pendingCamera = null;
        if (results.length > 0 && results[0] == PackageManager.PERMISSION_GRANTED) {
            request.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE});
        } else {
            request.deny();
        }
    }

    @SuppressWarnings("deprecation")
    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        // First launch and the settings were closed without saving: nothing to open.
        if (requestCode == REQ_SETTINGS && !AppPrefs.isConfigured(this)) {
            finish();
        }
    }

    private void showMenu() {
        // "Exit to tablet home" always works: it lifts the lock and opens the tablet's normal
        // home screen, even when this app is the Home screen (where closing would just reopen it).
        String[] items = {"App settings (server & printer)", "Reload page", "Go to start page", "Exit to tablet home"};
        new AlertDialog.Builder(this)
            .setTitle(getString(R.string.app_name) + " · " + Uri.parse(AppPrefs.baseUrl(this)).getHost())
            .setItems(items, (d, which) -> {
                if (which == 0) { openSettings(); }
                else if (which == 1) { web.reload(); }
                else if (which == 2) { loadStart(); }
                else {
                    // Leave properly: open the tablet's home and close the counter, so it isn't
                    // left in Recent apps. Home starts it again (still signed in).
                    pinAsked = false;
                    CookieManager.getInstance().flush();
                    TabletHome.open(this);
                    finishAndRemoveTask();
                }
            })
            .show();
    }

    // ── Display ─────────────────────────────────────────────────────────────────────────

    private void applyDisplayPrefs() {
        if (AppPrefs.keepAwake(this)) {
            getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        } else {
            getWindow().clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        }
        if (Build.VERSION.SDK_INT >= 30) {
            WindowInsetsController c = getWindow().getInsetsController();
            if (c != null) {
                if (AppPrefs.fullscreen(this)) {
                    c.hide(WindowInsets.Type.systemBars());
                    c.setSystemBarsBehavior(WindowInsetsController.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE);
                } else {
                    c.show(WindowInsets.Type.systemBars());
                }
            }
        }
        root.requestApplyInsets();
        applyPinning();
    }

    // ── Screen pinning ──────────────────────────────────────────────────────────────────

    private boolean pinAsked = false;

    private boolean isPinned() {
        android.app.ActivityManager am = (android.app.ActivityManager) getSystemService(ACTIVITY_SERVICE);
        return am != null && am.getLockTaskModeState() != android.app.ActivityManager.LOCK_TASK_MODE_NONE;
    }

    /** Pins the app when "Lock this tablet to the counter" is on (asking once per launch or
     *  settings change, so a declined prompt doesn't keep reappearing); unpins when it's off. */
    private void applyPinning() {
        try {
            if (AppPrefs.pinApp(this)) {
                if (!isPinned() && !pinAsked) {
                    pinAsked = true;
                    startLockTask();
                }
            } else if (isPinned()) {
                stopLockTask();
            }
        } catch (RuntimeException e) {
            // Pinning unavailable on this device: carry on unpinned.
        }
    }

    /** Keeps the page clear of the status bar, navigation bar and on-screen keyboard. */
    static void applyInsets(View v) {
        v.setOnApplyWindowInsetsListener((view, insets) -> {
            if (Build.VERSION.SDK_INT >= 30) {
                android.graphics.Insets bars = insets.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.ime());
                view.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            }
            return insets;
        });
    }

    // ── WebView ─────────────────────────────────────────────────────────────────────────

    @SuppressLint("SetJavaScriptEnabled")
    private void configure(WebView w) {
        WebSettings s = w.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setSupportMultipleWindows(true);
        s.setJavaScriptCanOpenWindowsAutomatically(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        s.setUserAgentString(s.getUserAgentString() + " SsvkCounterApp/" + BuildConfigCompat.versionName(this));
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(w, true);
        w.addJavascriptInterface(new PagePrint(w), "SsvkPage");
    }

    private boolean isAllowed(Uri u) {
        return u != null && u.getHost() != null && "https".equalsIgnoreCase(u.getScheme())
            && AppPrefs.allowedHosts(this).contains(u.getHost().toLowerCase());
    }

    private void openExternally(Uri u) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, u));
        } catch (ActivityNotFoundException ignored) { }
    }

    private class Client extends WebViewClient {
        private final boolean main;

        Client(boolean main) { this.main = main; }

        @Override
        public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
            Uri u = request.getUrl();
            if ("ssvk".equals(u.getScheme())) {
                if ("settings".equals(u.getHost())) { openSettings(); } else { loadStart(); }
                return true;
            }
            if (isAllowed(u) || "about".equals(u.getScheme())) {
                return false;
            }
            openExternally(u);
            return true;
        }

        @Override
        public void onPageStarted(WebView view, String url, Bitmap favicon) {
            if (main) {
                Uri u = Uri.parse(url);
                currentHost = isAllowed(u) ? u.getHost().toLowerCase() : "";
                progress.setVisibility(View.VISIBLE);
            }
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            if (main) {
                progress.setVisibility(View.GONE);
                // Back must never step into another server's pages, or (after logging out)
                // into the signed-in pages: forget the history when starting on a server
                // and whenever a sign-in page is showing.
                // The counter itself is a starting point too: after signing in, Back must open
                // the app menu, not step back onto the sign-in page.
                String path = Uri.parse(url).getPath();
                boolean signInPage = path != null && (path.equals("/login") || path.startsWith("/pos/login"));
                boolean counterPage = path != null && (path.endsWith("/pos") || path.equals("/pos/select"));
                if (clearHistoryOnNextLoad || signInPage || counterPage) {
                    clearHistoryOnNextLoad = false;
                    view.clearHistory();
                }
            }
            // window.print() does nothing in a WebView by default — route it to Android printing.
            view.evaluateJavascript("if(window.SsvkPage){window.print=function(){SsvkPage.print();};}", null);
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
            if (!main || !request.isForMainFrame()) {
                return;
            }
            progress.setVisibility(View.GONE);
            String host = Uri.parse(AppPrefs.baseUrl(MainActivity.this)).getHost();
            String html = "<html><head><meta name=viewport content='width=device-width,initial-scale=1'>"
                + "<style>body{font-family:sans-serif;background:#F2F4F3;color:#15201B;display:flex;align-items:center;justify-content:center;height:90vh;margin:0}"
                + "div{background:#fff;border:1px solid #E3E7E5;border-radius:16px;padding:28px;max-width:420px;text-align:center}"
                + "h2{margin:0 0 8px}p{color:#6B7770;margin:0 0 20px}a{display:inline-block;margin:4px;padding:12px 18px;border-radius:10px;text-decoration:none;font-weight:600}"
                + ".p{background:#173F33;color:#fff}.s{border:1px solid #E3E7E5;color:#15201B}</style></head><body><div>"
                + "<h2>Can't reach " + TextUtils.htmlEncode(host) + "</h2><p>" + TextUtils.htmlEncode(String.valueOf(error.getDescription()))
                + "<br>Check the Wi-Fi, then try again.</p><a class=p href='ssvk://retry'>Try again</a><a class=s href='ssvk://settings'>App settings</a></div></body></html>";
            view.loadDataWithBaseURL(null, html, "text/html", "UTF-8", null);
        }
    }

    /** Pop-up windows (receipt print view, till report) open over the counter, not instead of it. */
    private class Chrome extends WebChromeClient {
        @Override
        public void onPermissionRequest(PermissionRequest request) {
            runOnUiThread(() -> handleCameraRequest(request));
        }

        @Override
        public boolean onCreateWindow(WebView view, boolean isDialog, boolean isUserGesture, Message resultMsg) {
            WebView child = new WebView(MainActivity.this);
            configure(child);
            Dialog dialog = new Dialog(MainActivity.this, android.R.style.Theme_Material_Light_NoActionBar);
            dialog.requestWindowFeature(Window.FEATURE_NO_TITLE);

            LinearLayout box = new LinearLayout(MainActivity.this);
            box.setOrientation(LinearLayout.VERTICAL);
            box.setBackgroundColor(getColor(R.color.navy));
            LinearLayout bar = new LinearLayout(MainActivity.this);
            bar.setGravity(Gravity.CENTER_VERTICAL);
            bar.setPadding(16, 8, 16, 8);
            TextView title = new TextView(MainActivity.this);
            title.setTextColor(Color.WHITE);
            title.setTextSize(16);
            title.setSingleLine(true);
            title.setEllipsize(TextUtils.TruncateAt.END);
            Button print = new Button(MainActivity.this);
            print.setText("Print");
            Button close = new Button(MainActivity.this);
            close.setText("Close");
            bar.addView(title, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            bar.addView(print);
            bar.addView(close);
            box.addView(bar);
            box.addView(child, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
            dialog.setContentView(box);
            applyInsets(box);

            child.setWebViewClient(new Client(false) {
                @Override
                public void onPageFinished(WebView v, String url) {
                    super.onPageFinished(v, url);
                    title.setText(v.getTitle());
                }
            });
            child.setWebChromeClient(new WebChromeClient() {
                @Override
                public void onCloseWindow(WebView window) { dialog.dismiss(); }
            });
            print.setOnClickListener(x -> printPage(child));
            close.setOnClickListener(x -> dialog.dismiss());
            dialog.setOnDismissListener(d -> child.destroy());

            WebView.WebViewTransport transport = (WebView.WebViewTransport) resultMsg.obj;
            transport.setWebView(child);
            resultMsg.sendToTarget();
            dialog.show();
            if (dialog.getWindow() != null) {
                dialog.getWindow().setLayout(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT);
            }
            return true;
        }
    }

    private void printPage(WebView w) {
        PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
        String name = TextUtils.isEmpty(w.getTitle()) ? getString(R.string.app_name) : w.getTitle();
        pm.print(name, w.createPrintDocumentAdapter(name), new PrintAttributes.Builder().build());
    }

    /** window.print() for one WebView. */
    private class PagePrint {
        private final WebView w;

        PagePrint(WebView w) { this.w = w; }

        @JavascriptInterface
        public void print() { runOnUiThread(() -> printPage(w)); }
    }

    // ── Bridge used by public/js/print-agent.js ─────────────────────────────────────────

    private class Bridge {
        private boolean trusted() { return !currentHost.isEmpty(); }

        @JavascriptInterface
        public boolean isApp() { return true; }

        @JavascriptInterface
        public boolean hasPrinter() { return trusted() && AppPrefs.printer(MainActivity.this).isSet(); }

        @JavascriptInterface
        public String info() {
            JSONObject o = new JSONObject();
            try {
                o.put("version", BuildConfigCompat.versionName(MainActivity.this));
                o.put("server", AppPrefs.baseUrl(MainActivity.this));
                o.put("printer", AppPrefs.printer(MainActivity.this).describe());
            } catch (Exception ignored) { }
            return o.toString();
        }

        @JavascriptInterface
        public void openSettings() {
            if (trusted()) {
                runOnUiThread(MainActivity.this::openSettings);
            }
        }

        /** kind: "stub" (payload = stub object), "text" (payload = {text}), "test". Replies via window.__ssvkNativeDone. */
        @JavascriptInterface
        public void print(String kind, String payload, String callbackId) {
            if (!trusted()) {
                reply(callbackId, false, "Printing isn't allowed from this page.");
                return;
            }
            printQueue.execute(() -> {
                try {
                    AppPrefs.PrinterConfig cfg = AppPrefs.printer(MainActivity.this);
                    JSONObject p = payload == null || payload.isEmpty() ? new JSONObject() : new JSONObject(payload);
                    byte[] data;
                    if ("stub".equals(kind)) {
                        data = ReceiptPrinter.stub(p, cfg.width);
                    } else if ("text".equals(kind)) {
                        data = ReceiptPrinter.text(p.optString("text"));
                    } else {
                        data = ReceiptPrinter.testPage(cfg);
                    }
                    ReceiptPrinter.send(MainActivity.this, cfg, data);
                    reply(callbackId, true, null);
                } catch (Exception e) {
                    reply(callbackId, false, e.getMessage());
                }
            });
        }

        private void reply(String callbackId, boolean ok, String message) {
            JSONObject r = new JSONObject();
            try {
                r.put("success", ok);
                if (message != null) {
                    r.put("message", message);
                }
            } catch (Exception ignored) { }
            String js = "window.__ssvkNativeDone&&window.__ssvkNativeDone(" + JSONObject.quote(callbackId) + "," + r + ")";
            runOnUiThread(() -> web.evaluateJavascript(js, null));
        }
    }
}
