package dev.firstlightui.plugins.widgets

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.util.Base64
import android.util.Log
import com.nativephp.mobile.bridge.PHPBridge
import org.json.JSONArray
import org.json.JSONObject
import java.util.UUID

/**
 * Runs a widget button's PHP action without opening the app. NativePHP boots the app's PHP in the
 * background when the app is closed; when it can't, the press is queued and PHP takes the queue
 * on the next launch, matching FirstlightWidgetPresses on iOS.
 */
class FirstlightWidgetActionReceiver : BroadcastReceiver() {
    companion object {
        const val EXTRA_WIDGET = "firstlight.widget.id"
        const val EXTRA_ACTION = "firstlight.widget.action"
        private const val TAG = "Widgets"
        private const val RESULT_PREFIX = "widgets-result:"
        private const val QUEUE_PREFERENCES = "firstlight_widgets_queue"
        private const val QUEUE_KEY = "queued"
        private val runLock = Any()

        @Synchronized
        fun takeAll(context: Context): List<Map<String, Any>> {
            val preferences = context.applicationContext.getSharedPreferences(QUEUE_PREFERENCES, Context.MODE_PRIVATE)
            val entries = runCatching { JSONArray(preferences.getString(QUEUE_KEY, null) ?: "[]") }.getOrDefault(JSONArray())
            preferences.edit().remove(QUEUE_KEY).commit()
            return (0 until entries.length()).map { FirstlightWidget.toMap(entries.getJSONObject(it)) }
        }

        @Synchronized
        private fun enqueue(context: Context, entry: JSONObject) {
            val preferences = context.applicationContext.getSharedPreferences(QUEUE_PREFERENCES, Context.MODE_PRIVATE)
            val entries = runCatching { JSONArray(preferences.getString(QUEUE_KEY, null) ?: "[]") }.getOrDefault(JSONArray())
            entries.put(entry)
            while (entries.length() > 100) entries.remove(0)
            preferences.edit().putString(QUEUE_KEY, entries.toString()).commit()
        }
    }

    override fun onReceive(context: Context, intent: Intent) {
        val widget = intent.getStringExtra(EXTRA_WIDGET) ?: return
        val action = intent.getStringExtra(EXTRA_ACTION) ?: return
        val appContext = context.applicationContext
        val pending = goAsync()

        Thread {
            try {
                run(appContext, widget, action)
            } catch (e: Exception) {
                Log.w(TAG, "Widget action $action failed", e)
            } finally {
                pending.finish()
            }
        }.start()
    }

    private fun run(context: Context, widget: String, action: String) {
        val id = UUID.randomUUID().toString()
        val at = System.currentTimeMillis()
        val content = FirstlightWidget.content(context, widget) ?: JSONObject()
        val encoded = Base64.encodeToString(content.toString().toByteArray(), Base64.NO_WRAP)

        val output = synchronized(runLock) {
            PHPBridge.runArtisan(context, "widgets:run --widget=$widget --action=$action --id=$id --at=$at --content=$encoded")
        }

        if (output == null) {
            enqueue(context, JSONObject().put("id", id).put("widget", widget).put("action", action).put("at", at).put("content", content))
            return
        }

        val result = output.lineSequence().lastOrNull { it.startsWith(RESULT_PREFIX) }
            ?.let { runCatching { JSONObject(it.removePrefix(RESULT_PREFIX)) }.getOrNull() }

        if (result?.optBoolean("ran") != true) {
            Log.w(TAG, "Widget action $action failed: ${output.takeLast(300)}")
            return
        }

        result.optJSONObject("content")?.let { FirstlightWidget.set(context, widget, it) }
    }
}
