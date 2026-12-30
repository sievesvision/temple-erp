package org.hasq.ssvkcounter;

import android.app.Activity;
import android.content.Intent;
import android.os.Bundle;

/**
 * The tablet's Home screen entry: opens the counter (MainActivity) in its own normal task and
 * closes at once. Android won't pin (lock-task) the Home task itself, so the counter must not
 * run in it if "Lock this tablet to the counter" is to work after Home is pressed.
 */
public class HomeActivity extends Activity {
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        startActivity(new Intent(this, MainActivity.class)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_REORDER_TO_FRONT));
        finish();
        overridePendingTransition(0, 0);
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        startActivity(new Intent(this, MainActivity.class)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_REORDER_TO_FRONT));
        finish();
    }
}
