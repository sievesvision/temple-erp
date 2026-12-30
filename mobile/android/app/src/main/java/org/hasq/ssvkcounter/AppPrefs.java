package org.hasq.ssvkcounter;

import android.content.Context;
import android.content.SharedPreferences;
import android.net.Uri;

import java.util.HashSet;
import java.util.Set;

/**
 * Everything this tablet remembers about itself: which server it opens (Test, Production or a
 * custom address), the page it starts on, and its receipt printer. Kept on the device only —
 * the same idea as the browser-saved "This computer's printer" on the web counter.
 */
public final class AppPrefs {

    public static final String TEST_URL = "https://test.hasq.org";
    public static final String PROD_URL = "https://hasq.org";
    // The counter chooser: signed out it goes to the PIN login, and once signed in it opens
    // the one counter the account uses (or lets it pick, when it has more than one).
    public static final String DEFAULT_START_PATH = "/pos/select";

    public static final String SERVER_TEST = "test";
    public static final String SERVER_PROD = "prod";
    public static final String SERVER_CUSTOM = "custom";

    public static final String PRINTER_NONE = "none";
    public static final String PRINTER_NETWORK = "network";
    public static final String PRINTER_BLUETOOTH = "bluetooth";

    private AppPrefs() {}

    private static SharedPreferences p(Context c) {
        return c.getSharedPreferences("ssvk_counter", Context.MODE_PRIVATE);
    }

    public static boolean isConfigured(Context c) { return p(c).getBoolean("configured", false); }

    public static String server(Context c) { return p(c).getString("server", SERVER_TEST); }
    public static String customUrl(Context c) { return p(c).getString("custom_url", ""); }
    /** When the settings were last saved (0 if never) — lets an old settings screen notice it is stale. */
    public static long savedAt(Context c) { return p(c).getLong("saved_at", 0L); }

    public static String startPath(Context c) { return p(c).getString("start_path", DEFAULT_START_PATH); }
    public static boolean keepAwake(Context c) { return p(c).getBoolean("keep_awake", true); }
    public static boolean fullscreen(Context c) { return p(c).getBoolean("fullscreen", false); }
    /** Screen pinning: keep the tablet in this app (Android's app pinning). */
    public static boolean pinApp(Context c) { return p(c).getBoolean("pin_app", false); }

    /** Base address of the chosen server, without a trailing slash. */
    public static String baseUrl(Context c) {
        String s = server(c);
        if (SERVER_PROD.equals(s)) {
            return PROD_URL;
        }
        if (SERVER_CUSTOM.equals(s)) {
            String u = normaliseUrl(customUrl(c));
            if (u != null) {
                return u;
            }
        }
        return TEST_URL;
    }

    public static String startUrl(Context c) {
        String path = startPath(c).trim();
        if (path.isEmpty()) {
            path = DEFAULT_START_PATH;
        }
        if (!path.startsWith("/")) {
            path = "/" + path;
        }
        return baseUrl(c) + path;
    }

    /** https://host[:port] from whatever was typed, or null when it isn't a usable https address. */
    public static String normaliseUrl(String raw) {
        if (raw == null) {
            return null;
        }
        String s = raw.trim();
        if (s.isEmpty()) {
            return null;
        }
        if (!s.contains("://")) {
            s = "https://" + s;
        }
        Uri u = Uri.parse(s);
        if (!"https".equalsIgnoreCase(u.getScheme()) || u.getHost() == null || u.getHost().isEmpty()) {
            return null;
        }
        return "https://" + u.getHost().toLowerCase() + (u.getPort() > 0 ? ":" + u.getPort() : "");
    }

    /**
     * Hosts whose pages may use the app's printer bridge and stay inside the app. Anything
     * else opens in the normal browser, so a stray link can never drive the receipt printer.
     */
    public static Set<String> allowedHosts(Context c) {
        Set<String> hosts = new HashSet<>();
        hosts.add("hasq.org");
        hosts.add("www.hasq.org");
        hosts.add("test.hasq.org");
        String custom = normaliseUrl(customUrl(c));
        if (SERVER_CUSTOM.equals(server(c)) && custom != null) {
            hosts.add(Uri.parse(custom).getHost());
        }
        return hosts;
    }

    public static PrinterConfig printer(Context c) {
        SharedPreferences s = p(c);
        PrinterConfig cfg = new PrinterConfig();
        cfg.type = s.getString("printer_type", PRINTER_NONE);
        cfg.ip = s.getString("printer_ip", "");
        cfg.port = s.getInt("printer_port", 9100);
        cfg.btAddress = s.getString("printer_bt_address", "");
        cfg.btName = s.getString("printer_bt_name", "");
        cfg.width = s.getInt("printer_width", 48);
        return cfg;
    }

    public static void save(Context c, String server, String customUrl, String startPath, PrinterConfig printer,
                            boolean keepAwake, boolean fullscreen, boolean pinApp) {
        p(c).edit()
            .putBoolean("configured", true)
            .putLong("saved_at", System.currentTimeMillis())
            .putString("server", server)
            .putString("custom_url", customUrl == null ? "" : customUrl.trim())
            .putString("start_path", startPath == null || startPath.trim().isEmpty() ? DEFAULT_START_PATH : startPath.trim())
            .putString("printer_type", printer.type)
            .putString("printer_ip", printer.ip == null ? "" : printer.ip.trim())
            .putInt("printer_port", printer.port > 0 ? printer.port : 9100)
            .putString("printer_bt_address", printer.btAddress == null ? "" : printer.btAddress)
            .putString("printer_bt_name", printer.btName == null ? "" : printer.btName)
            .putInt("printer_width", printer.width == 32 ? 32 : 48)
            .putBoolean("keep_awake", keepAwake)
            .putBoolean("fullscreen", fullscreen)
            .putBoolean("pin_app", pinApp)
            .apply();
    }

    /** One receipt printer: on the Wi-Fi network (raw port 9100) or paired over Bluetooth. */
    public static final class PrinterConfig {
        public String type = PRINTER_NONE;
        public String ip = "";
        public int port = 9100;
        public String btAddress = "";
        public String btName = "";
        /** Characters per line: 48 for 80 mm paper (Epson TM-m30 / TM-T82), 32 for 58 mm. */
        public int width = 48;

        public boolean isSet() {
            if (PRINTER_NETWORK.equals(type)) {
                return ip != null && !ip.trim().isEmpty();
            }
            if (PRINTER_BLUETOOTH.equals(type)) {
                return btAddress != null && !btAddress.isEmpty();
            }
            return false;
        }

        public String describe() {
            if (PRINTER_NETWORK.equals(type)) {
                return "Wi-Fi printer " + ip + (port != 9100 ? ":" + port : "");
            }
            if (PRINTER_BLUETOOTH.equals(type)) {
                return "Bluetooth printer " + (btName.isEmpty() ? btAddress : btName);
            }
            return "No printer";
        }
    }
}
