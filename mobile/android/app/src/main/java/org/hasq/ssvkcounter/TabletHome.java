package org.hasq.ssvkcounter;

import android.app.Activity;
import android.content.Intent;
import android.content.pm.ResolveInfo;
import android.widget.Toast;

/**
 * Leaves the counter for the tablet's normal home screen (its app drawer): lifts the
 * screen-pinning lock and opens the other launcher, even when this app is the Home screen.
 */
final class TabletHome {
    private TabletHome() { }

    static void open(Activity a) {
        try { a.stopLockTask(); } catch (RuntimeException ignored) { }
        Intent home = new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME);
        for (ResolveInfo ri : a.getPackageManager().queryIntentActivities(home, 0)) {
            if (ri.activityInfo != null && !a.getPackageName().equals(ri.activityInfo.packageName)) {
                Intent i = new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME)
                    .setClassName(ri.activityInfo.packageName, ri.activityInfo.name)
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
                try { a.startActivity(i); return; } catch (RuntimeException ignored) { }
            }
        }
        Toast.makeText(a, "No other home screen on this tablet.", Toast.LENGTH_LONG).show();
    }
}
