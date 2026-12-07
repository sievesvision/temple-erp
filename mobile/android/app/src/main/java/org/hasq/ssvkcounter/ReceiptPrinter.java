package org.hasq.ssvkcounter;

import android.Manifest;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothManager;
import android.bluetooth.BluetoothSocket;
import android.content.Context;
import android.content.pm.PackageManager;
import android.net.ConnectivityManager;
import android.net.LinkAddress;
import android.net.LinkProperties;
import android.net.Network;
import android.os.Build;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.OutputStream;
import java.net.Inet4Address;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.net.Socket;
import java.nio.charset.StandardCharsets;
import java.text.Normalizer;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Collections;
import java.util.Date;
import java.util.List;
import java.util.Locale;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.TimeUnit;

/**
 * ESC/POS printing straight from the tablet — the app's replacement for the Windows Print
 * Agent (print-agent/main.go). Same three jobs and the same ticket-stub layout as the agent,
 * sent either over the Wi-Fi network (raw TCP, port 9100 — every Epson TM network printer
 * listens there) or over Bluetooth (serial port profile) to a printer paired in Android's
 * Bluetooth settings. Every call here blocks, so callers run it off the main thread.
 */
public final class ReceiptPrinter {

    private static final UUID SPP = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB");

    private static final byte[] INIT = {0x1b, 0x40};
    private static final byte[] CENTER = {0x1b, 0x61, 0x01};
    private static final byte[] LEFT = {0x1b, 0x61, 0x00};
    private static final byte[] BOLD_ON = {0x1b, 0x45, 0x01};
    private static final byte[] BOLD_OFF = {0x1b, 0x45, 0x00};
    private static final byte[] SIZE_BIG = {0x1d, 0x21, 0x11};
    private static final byte[] SIZE_NORMAL = {0x1d, 0x21, 0x00};
    private static final byte[] CUT = {0x1d, 0x56, 0x41, 0x03}; // feed 3 lines, then full cut

    private ReceiptPrinter() {}

    // ── Jobs ────────────────────────────────────────────────────────────────────────────

    /** A ticket stub, laid out exactly like the Print Agent's /print-stub. */
    public static byte[] stub(JSONObject s, int width) {
        Builder b = new Builder();
        b.raw(INIT).raw(CENTER).raw(BOLD_ON);
        b.text(wrap(s.optString("temple_name").toUpperCase(Locale.ROOT), width));
        b.raw(BOLD_OFF);
        String subtitle = s.optString("temple_subtitle");
        if (!subtitle.isEmpty()) {
            b.text(wrap(subtitle, width));
        }
        b.text(rule(width));
        b.raw(BOLD_ON);
        b.text(wrap(s.optString("ticket_name").toUpperCase(Locale.ROOT), width));
        b.raw(SIZE_BIG).text(s.optString("price_text") + "\n").raw(SIZE_NORMAL);
        b.raw(BOLD_OFF);
        b.text(wrap(s.optString("order_meta"), width));
        String customer = s.optString("customer_name");
        if (!customer.isEmpty()) {
            b.text(wrap(customer, width));
        }
        b.text(rule(width));
        b.raw(BOLD_ON).text(s.optString("stub_number") + "\n").raw(BOLD_OFF);
        b.raw(CUT);
        return b.bytes();
    }

    /** A card-terminal receipt, printed exactly as supplied (never reformatted). */
    public static byte[] text(String body) {
        String t = body == null ? "" : body;
        if (!t.endsWith("\n")) {
            t += "\n";
        }
        return new Builder().raw(INIT).raw(LEFT).text(t).raw(CUT).bytes();
    }

    public static byte[] testPage(AppPrefs.PrinterConfig cfg) {
        String when = new SimpleDateFormat("dd MMM yyyy, h:mm a", Locale.ENGLISH).format(new Date());
        return new Builder()
            .raw(INIT).raw(CENTER).raw(BOLD_ON).text("SSVK COUNTER - TEST PRINT\n").raw(BOLD_OFF)
            .text(when + "\n")
            .text(cfg.describe() + "\n")
            .text(rule(cfg.width))
            .text("Connection OK\n")
            .raw(CUT)
            .bytes();
    }

    // ── Sending ─────────────────────────────────────────────────────────────────────────

    public static void send(Context context, AppPrefs.PrinterConfig cfg, byte[] data) throws Exception {
        if (AppPrefs.PRINTER_NETWORK.equals(cfg.type) && cfg.isSet()) {
            sendNetwork(cfg.ip.trim(), cfg.port > 0 ? cfg.port : 9100, data);
        } else if (AppPrefs.PRINTER_BLUETOOTH.equals(cfg.type) && cfg.isSet()) {
            sendBluetooth(context, cfg.btAddress, data);
        } else {
            throw new IllegalStateException("No receipt printer is set up in the app settings.");
        }
    }

    private static void sendNetwork(String ip, int port, byte[] data) throws IOException {
        try (Socket socket = new Socket()) {
            socket.connect(new InetSocketAddress(ip, port), 5000);
            socket.setSoTimeout(5000);
            OutputStream out = socket.getOutputStream();
            out.write(data);
            out.flush();
            pause(250); // let the printer take the last bytes before the socket closes
        } catch (IOException e) {
            throw new IOException("Couldn't reach the printer at " + ip + ":" + port + " — is it on and on this Wi-Fi?", e);
        }
    }

    private static void sendBluetooth(Context context, String address, byte[] data) throws Exception {
        if (!hasBluetoothPermission(context)) {
            throw new SecurityException("Allow the app to use Bluetooth (App settings → Printer) to print.");
        }
        BluetoothAdapter adapter = adapter(context);
        if (adapter == null) {
            throw new IllegalStateException("This tablet has no Bluetooth.");
        }
        if (!adapter.isEnabled()) {
            throw new IllegalStateException("Bluetooth is turned off.");
        }
        BluetoothDevice device = adapter.getRemoteDevice(address);
        BluetoothSocket socket = device.createRfcommSocketToServiceRecord(SPP);
        try {
            socket.connect();
            OutputStream out = socket.getOutputStream();
            out.write(data);
            out.flush();
            pause(600); // Bluetooth drains slower than Wi-Fi
        } catch (IOException e) {
            throw new IOException("Couldn't connect to the Bluetooth printer — is it on and paired with this tablet?", e);
        } finally {
            try { socket.close(); } catch (IOException ignored) { }
        }
    }

    // ── Bluetooth helpers ───────────────────────────────────────────────────────────────

    public static boolean hasBluetoothPermission(Context context) {
        return Build.VERSION.SDK_INT < Build.VERSION_CODES.S
            || context.checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED;
    }

    public static BluetoothAdapter adapter(Context context) {
        BluetoothManager m = (BluetoothManager) context.getSystemService(Context.BLUETOOTH_SERVICE);
        return m == null ? null : m.getAdapter();
    }

    /** Printers already paired in Android's Bluetooth settings: [name, address] pairs. */
    @SuppressWarnings("MissingPermission")
    public static List<String[]> pairedDevices(Context context) {
        List<String[]> out = new ArrayList<>();
        BluetoothAdapter a = adapter(context);
        if (a == null || !hasBluetoothPermission(context) || !a.isEnabled()) {
            return out;
        }
        for (BluetoothDevice d : a.getBondedDevices()) {
            String name = d.getName();
            out.add(new String[]{name == null || name.isEmpty() ? d.getAddress() : name, d.getAddress()});
        }
        return out;
    }

    // ── Finding network printers ───────────────────────────────────────────────────────

    /** This tablet's own Wi-Fi IPv4 address, or null when it isn't on a network. */
    public static Inet4Address localAddress(Context context) {
        ConnectivityManager cm = (ConnectivityManager) context.getSystemService(Context.CONNECTIVITY_SERVICE);
        Network n = cm == null ? null : cm.getActiveNetwork();
        LinkProperties lp = n == null ? null : cm.getLinkProperties(n);
        if (lp == null) {
            return null;
        }
        for (LinkAddress la : lp.getLinkAddresses()) {
            InetAddress a = la.getAddress();
            if (a instanceof Inet4Address && !a.isLoopbackAddress()) {
                return (Inet4Address) a;
            }
        }
        return null;
    }

    /**
     * Every address on this tablet's /24 network that accepts a connection on the printer port —
     * receipt printers answer there; computers and phones almost never do.
     */
    public static List<String> scan(Context context, int port) throws InterruptedException {
        Inet4Address self = localAddress(context);
        if (self == null) {
            return Collections.emptyList();
        }
        byte[] ip = self.getAddress();
        String prefix = (ip[0] & 0xff) + "." + (ip[1] & 0xff) + "." + (ip[2] & 0xff) + ".";
        int own = ip[3] & 0xff;
        List<String> found = Collections.synchronizedList(new ArrayList<>());
        ExecutorService pool = Executors.newFixedThreadPool(48);
        for (int i = 1; i < 255; i++) {
            if (i == own) {
                continue;
            }
            final String host = prefix + i;
            pool.execute(() -> {
                try (Socket s = new Socket()) {
                    s.connect(new InetSocketAddress(host, port), 400);
                    found.add(host);
                } catch (IOException ignored) { }
            });
        }
        pool.shutdown();
        pool.awaitTermination(20, TimeUnit.SECONDS);
        List<String> sorted = new ArrayList<>(found);
        sorted.sort((a, b) -> Integer.compare(lastOctet(a), lastOctet(b)));
        return sorted;
    }

    private static int lastOctet(String ip) {
        return Integer.parseInt(ip.substring(ip.lastIndexOf('.') + 1));
    }

    // ── Text helpers ────────────────────────────────────────────────────────────────────

    private static String rule(int width) {
        StringBuilder sb = new StringBuilder();
        for (int i = 0; i < width; i++) {
            sb.append('-');
        }
        return sb.append('\n').toString();
    }

    /** Word-wraps to the paper width so long names aren't cut mid-word by the printer. */
    static String wrap(String text, int width) {
        StringBuilder out = new StringBuilder();
        StringBuilder line = new StringBuilder();
        for (String word : text.trim().split("\\s+")) {
            if (word.isEmpty()) {
                continue;
            }
            if (line.length() > 0 && line.length() + 1 + word.length() > width) {
                out.append(line).append('\n');
                line.setLength(0);
            }
            if (line.length() > 0) {
                line.append(' ');
            }
            line.append(word);
        }
        if (line.length() > 0) {
            out.append(line).append('\n');
        }
        return out.toString();
    }

    private static void pause(long ms) {
        try { Thread.sleep(ms); } catch (InterruptedException e) { Thread.currentThread().interrupt(); }
    }

    /** Collects ESC/POS commands and text; text is reduced to plain ASCII the printer can show. */
    private static final class Builder {
        private final ByteArrayOutputStream out = new ByteArrayOutputStream();

        Builder raw(byte[] b) {
            out.write(b, 0, b.length);
            return this;
        }

        Builder text(String s) {
            String plain = Normalizer.normalize(s, Normalizer.Form.NFD).replaceAll("\\p{M}", "")
                .replace('—', '-').replace('–', '-').replace('·', '-')
                .replace('‘', '\'').replace('’', '\'').replace('“', '"').replace('”', '"')
                .replace("\r\n", "\n").replaceAll("[^\\x0A\\x20-\\x7E]", "?");
            byte[] b = plain.getBytes(StandardCharsets.US_ASCII);
            out.write(b, 0, b.length);
            return this;
        }

        byte[] bytes() { return out.toByteArray(); }
    }
}
