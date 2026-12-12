package dev.firstlightui.plugins.widgets

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.res.ColorStateList
import android.graphics.Color
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.SystemClock
import android.view.View
import android.widget.RemoteViews
import com.nativephp.mobile.R
import org.json.JSONArray
import org.json.JSONObject

/**
 * A home-screen widget for one entry in config/widgets.php. Android needs a receiver class per
 * widget, so the build hook declares the slots in use (FirstlightWidget0 to 4) with the widget's
 * id in meta-data. The launcher draws what PHP last set, stored here, with the app closed.
 *
 * These widgets are home-screen only (widgetCategory home_screen), which a phone shows only when
 * unlocked, so private content shows in full; the locked text is for the iOS Lock Screen.
 */
open class FirstlightWidget : AppWidgetProvider() {
    companion object {
        const val SLOTS = 5
        const val LINK_SCHEME = "firstlight-widget"
        private const val MAIN_ACTIVITY = "com.nativephp.mobile.ui.MainActivity"
        private const val PREFERENCES = "firstlight_widgets"

        /** Below this width a widget is small: rows and buttons need a medium widget. */
        private const val MEDIUM_WIDTH_DP = 200

        private val ROWS = listOf(
            Triple(R.id.firstlight_widget_row_0, R.id.firstlight_widget_row_0_label, R.id.firstlight_widget_row_0_detail),
            Triple(R.id.firstlight_widget_row_1, R.id.firstlight_widget_row_1_label, R.id.firstlight_widget_row_1_detail),
            Triple(R.id.firstlight_widget_row_2, R.id.firstlight_widget_row_2_label, R.id.firstlight_widget_row_2_detail),
        )
        private val BUTTONS = listOf(R.id.firstlight_widget_button_0, R.id.firstlight_widget_button_1)

        private fun slotName(slot: Int) = "dev.firstlightui.plugins.widgets.FirstlightWidget$slot"

        fun widgetId(context: Context, component: ComponentName): String? = try {
            context.packageManager.getReceiverInfo(component, PackageManager.GET_META_DATA).metaData?.getString("dev.firstlightui.widgets.id")
        } catch (_: PackageManager.NameNotFoundException) {
            null
        }

        /** The declared slot showing this widget, if any. */
        fun component(context: Context, id: String): ComponentName? = (0 until SLOTS)
            .map { ComponentName(context, slotName(it)) }
            .firstOrNull { widgetId(context, it) == id }

        private fun preferences(context: Context) =
            context.applicationContext.getSharedPreferences(PREFERENCES, Context.MODE_PRIVATE)

        @Synchronized
        fun content(context: Context, id: String): JSONObject? =
            preferences(context).getString("content.$id", null)?.let { runCatching { JSONObject(it) }.getOrNull() }

        /** Stores what PHP set and redraws every copy of the widget. */
        @Synchronized
        fun set(context: Context, id: String, content: JSONObject) {
            preferences(context).edit().putString("content.$id", content.toString()).commit()
            val component = component(context, id) ?: return
            val manager = AppWidgetManager.getInstance(context)
            manager.getAppWidgetIds(component).forEach { draw(context, manager, it, id) }
        }

        fun draw(context: Context, manager: AppWidgetManager, appWidgetId: Int, id: String) {
            val width = manager.getAppWidgetOptions(appWidgetId).getInt(AppWidgetManager.OPTION_APPWIDGET_MIN_WIDTH, 0)
            manager.updateAppWidget(appWidgetId, views(context, id, content(context, id), width >= MEDIUM_WIDTH_DP))
        }

        private fun views(context: Context, id: String, content: JSONObject?, medium: Boolean): RemoteViews {
            val views = RemoteViews(context.packageName, R.layout.firstlight_widget)
            views.setImageViewResource(R.id.firstlight_widget_icon, context.applicationInfo.icon)

            if (content == null) {
                views.setTextViewText(R.id.firstlight_widget_title, context.applicationInfo.loadLabel(context.packageManager))
                views.setTextViewText(R.id.firstlight_widget_subtitle, context.getString(R.string.firstlight_widget_empty))
                listOf(R.id.firstlight_widget_value, R.id.firstlight_widget_countdown, R.id.firstlight_widget_progress,
                    R.id.firstlight_widget_rows, R.id.firstlight_widget_buttons).forEach { views.setViewVisibility(it, View.GONE) }
                views.setOnClickPendingIntent(R.id.firstlight_widget_root, open(context, id, null))
                return views
            }

            val tint = content.text("color")?.let { runCatching { Color.parseColor(it) }.getOrNull() }
            views.setTextViewText(R.id.firstlight_widget_title, content.getString("title"))
            tint?.let { views.setTextColor(R.id.firstlight_widget_title, it) }
            views.text(R.id.firstlight_widget_value, content.text("value"))
            views.text(R.id.firstlight_widget_subtitle, content.text("subtitle"))

            // The Chronometer counts down on the launcher's clock, so the app needn't redraw it.
            val endsAt = if (content.has("ends_at")) content.getLong("ends_at") * 1000 else null
            val remaining = endsAt?.minus(System.currentTimeMillis())
            if (remaining != null && remaining > 0) {
                views.setChronometer(R.id.firstlight_widget_countdown, SystemClock.elapsedRealtime() + remaining, null, true)
                views.setChronometerCountDown(R.id.firstlight_widget_countdown, true)
                views.setViewVisibility(R.id.firstlight_widget_countdown, View.VISIBLE)
            } else {
                views.setViewVisibility(R.id.firstlight_widget_countdown, View.GONE)
            }

            if (content.has("progress")) {
                views.setProgressBar(R.id.firstlight_widget_progress, 100, (content.getDouble("progress") * 100).toInt(), false)
                if (tint != null && Build.VERSION.SDK_INT >= 31) {
                    views.setColorStateList(R.id.firstlight_widget_progress, "setProgressTintList", ColorStateList.valueOf(tint))
                }
                views.setViewVisibility(R.id.firstlight_widget_progress, View.VISIBLE)
            } else {
                views.setViewVisibility(R.id.firstlight_widget_progress, View.GONE)
            }

            val rows = content.optJSONArray("rows") ?: JSONArray()
            ROWS.forEachIndexed { index, (row, label, detail) ->
                val item = rows.optJSONObject(index)
                views.setViewVisibility(row, if (medium && item != null) View.VISIBLE else View.GONE)
                if (item != null) {
                    views.setTextViewText(label, item.getString("label"))
                    views.text(detail, item.text("detail"))
                }
            }

            // A home-screen widget is only on screen unlocked, so unlock-only buttons need nothing more.
            val buttons = content.optJSONArray("buttons") ?: JSONArray()
            BUTTONS.forEachIndexed { index, view ->
                val button = buttons.optJSONObject(index)
                views.setViewVisibility(view, if (medium && button != null) View.VISIBLE else View.GONE)
                if (button != null) {
                    views.setTextViewText(view, button.getString("label"))
                    tint?.let { views.setTextColor(view, it) }
                    views.setOnClickPendingIntent(view, press(context, id, button.getString("id")))
                }
            }
            views.setViewVisibility(R.id.firstlight_widget_buttons, if (medium && buttons.length() > 0) View.VISIBLE else View.GONE)
            // The right-hand column holds the rows and the buttons.
            views.setViewVisibility(R.id.firstlight_widget_rows, if (medium && (rows.length() > 0 || buttons.length() > 0)) View.VISIBLE else View.GONE)

            views.setOnClickPendingIntent(R.id.firstlight_widget_root, open(context, id, content.text("link")))
            return views
        }

        /** Opens the app, at the content's link when it has one. */
        private fun open(context: Context, id: String, link: String?): PendingIntent {
            val intent = if (link != null && link.startsWith("/") && !link.startsWith("//")) {
                Intent(Intent.ACTION_VIEW, Uri.parse("$LINK_SCHEME://$link"))
            } else {
                Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_LAUNCHER)
            }
            intent.setClassName(context, MAIN_ACTIVITY).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP)
            return PendingIntent.getActivity(context, id.hashCode(), intent, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        }

        private fun press(context: Context, id: String, action: String): PendingIntent {
            val intent = Intent(context, FirstlightWidgetActionReceiver::class.java)
                .putExtra(FirstlightWidgetActionReceiver.EXTRA_WIDGET, id)
                .putExtra(FirstlightWidgetActionReceiver.EXTRA_ACTION, action)
            return PendingIntent.getBroadcast(context, (id + action).hashCode(), intent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        }

        private fun JSONObject.text(name: String): String? =
            if (has(name) && !isNull(name)) getString(name).takeIf { it.isNotEmpty() } else null

        private fun RemoteViews.text(view: Int, value: String?) {
            setViewVisibility(view, if (value == null) View.GONE else View.VISIBLE)
            if (value != null) setTextViewText(view, value)
        }

        fun toMap(json: JSONObject): Map<String, Any> = json.keys().asSequence().associateWith { key ->
            when (val value = json.get(key)) {
                is JSONObject -> toMap(value)
                is JSONArray -> (0 until value.length()).map { value.get(it).let { item -> if (item is JSONObject) toMap(item) else item } }
                else -> value
            }
        }
    }

    private fun id(context: Context) = widgetId(context, ComponentName(context, javaClass))

    override fun onUpdate(context: Context, manager: AppWidgetManager, appWidgetIds: IntArray) {
        val id = id(context) ?: return
        appWidgetIds.forEach { draw(context, manager, it, id) }
    }

    override fun onAppWidgetOptionsChanged(context: Context, manager: AppWidgetManager, appWidgetId: Int, options: Bundle) {
        id(context)?.let { draw(context, manager, appWidgetId, it) }
    }
}

class FirstlightWidget0 : FirstlightWidget()
class FirstlightWidget1 : FirstlightWidget()
class FirstlightWidget2 : FirstlightWidget()
class FirstlightWidget3 : FirstlightWidget()
class FirstlightWidget4 : FirstlightWidget()
