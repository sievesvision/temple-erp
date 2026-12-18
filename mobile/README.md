# SSVK Counter: Android app

The counter (Ticket POS, bookings, Till) as an Android app for tablets. It opens the live
web system full-screen and prints receipts on an Epson thermal printer over Wi-Fi or
Bluetooth. This replaces the Windows Print Agent, which can't run on Android.

Web pages still come from the server, so a normal deploy updates the counter on every
tablet. You only build a new app when something in `mobile/android` changes.

## Using it

**First launch** opens **App settings**:

- **Server:** Test (test.hasq.org), Production (hasq.org), or another https address.
  You can switch at any time. The app asks for confirmation before switching to Production.
- **Start page:** `/admin/tickets/pos` by default.
- **Receipt printer:**
  - **Wi-Fi:** tap **Find printers on this Wi-Fi** to scan the tablet's network for
    printers (port 9100), then tap one. You can also type the IP address. To find the
    address, hold an Epson's Feed button while switching it on; it prints its network
    settings.
  - **Bluetooth:** tap **Pair a new printer**, pair the Epson in Android's Bluetooth
    settings (PIN is usually `0000`), come back, tap **Refresh list** and choose it.
  - **Paper width:** 80 mm (TM-m30, TM-T82, TM-T88) or 58 mm.
  - **Print a test page** checks the printer before you save.
- **Display:** keep the screen on; full screen (hides the status and navigation bars).

**Getting back to settings later:** use **Account → App settings** on the counter, or press
**Back** on the first page (that menu also has Reload and Close app).

**Register pairing:** pair each tablet as a register (Settings → Registers →
`/register/pair`) so it gets its own default EFT terminal. The app keeps the pairing and
the login between launches.

## How printing works

`public/js/print-agent.js` checks for `window.SsvkNative` (added by the app). Inside the
app, ticket stubs, card-terminal receipts and test prints go to the app, which sends
ESC/POS straight to the printer. In a normal browser nothing changes; it still uses the
Windows Print Agent. Only pages on hasq.org, www.hasq.org, test.hasq.org (or the custom
server you set) can use the printer. Links to anything else open in the normal browser.

Pop-up pages (the browser receipt view, the Till report) open over the counter with
**Print** and **Close** buttons. **Print** uses Android's own printing.

## Building

You need Android Studio, which provides the Android SDK and its own Java. From `mobile/android`:

```
set JAVA_HOME=C:\Program Files\Android\Android Studio\jbr
gradlew assembleDebug
```

The APK is written to `app/build/outputs/apk/debug/app-debug.apk`. The debug app is named
`org.hasq.ssvkcounter.debug`, so it can sit next to a release install.
`local.properties` must point at the SDK (`sdk.dir=C:/Users/<you>/AppData/Local/Android/Sdk`).
Android Studio writes this file when you open the folder.

Opening `mobile/android` in Android Studio also works; use **Run** to install on a
connected tablet.

### Release build (for real tablets / Play Store)

1. Create a signing key once, and keep it safe. Every future update must be signed with
   the same key.
   ```
   mkdir keystore
   "%JAVA_HOME%\bin\keytool" -genkeypair -v -keystore keystore\ssvk-counter.jks -alias ssvk -keyalg RSA -keysize 2048 -validity 10000
   ```
2. Create `mobile/android/keystore.properties`. It is not committed:
   ```
   storeFile=keystore/ssvk-counter.jks
   storePassword=...
   keyAlias=ssvk
   keyPassword=...
   ```
3. `gradlew assembleRelease` builds `app/build/outputs/apk/release/app-release.apk`.
   `gradlew bundleRelease` builds the `.aab` file for the Play Store.
4. Before each new release, increase `versionCode` (and `versionName`) in `app/build.gradle`.

## Getting it onto tablets

- **A few tablets:** copy the APK to the tablet and open it. Allow "install unknown apps"
  for the file manager or browser when asked.
- **Managed tablets:** push the APK through your device management (Android Enterprise /
  MDM). Its kiosk mode can lock the tablet to this app.
- **Play Store:** a Google Play developer account ($25 one-off). Upload the `.aab` as an
  **internal** or **closed** test so only your staff can install it and updates arrive
  automatically.
- **Simple lock-down without MDM:** Android Settings → Security → App pinning.
