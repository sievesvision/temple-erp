package org.hasq.ssvkcounter;

import android.content.Context;
import android.content.pm.PackageManager;

/** The app's version name, read from the package (AGP 9 no longer generates BuildConfig by default). */
final class BuildConfigCompat {
    private BuildConfigCompat() {}

    static String versionName(Context c) {
        try {
            return c.getPackageManager().getPackageInfo(c.getPackageName(), 0).versionName;
        } catch (PackageManager.NameNotFoundException e) {
            return "?";
        }
    }
}
