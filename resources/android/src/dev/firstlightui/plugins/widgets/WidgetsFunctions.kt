package dev.firstlightui.plugins.widgets

import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction
import com.nativephp.mobile.bridge.BridgeResponse
import org.json.JSONObject

/** Bridge functions called from PHP through nativephp_call(), matching WidgetsFunctions.swift. */
object WidgetsFunctions {
    /** Widgets.Set {"id", "content"} */
    class Set(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = parameters["id"] as? String
            val content = when (val raw = parameters["content"]) {
                is JSONObject -> raw
                is Map<*, *> -> JSONObject(raw)
                else -> null
            }
            if (id.isNullOrEmpty() || content == null || !content.has("title")) {
                return BridgeResponse.error("invalid_payload", "id and content are required")
            }
            FirstlightWidget.set(activity.applicationContext, id, content)
            return BridgeResponse.success(mapOf("set" to true))
        }
    }

    /** Widgets.Get {"id"} -> {"content"} */
    class Get(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val content = FirstlightWidget.content(activity.applicationContext, parameters["id"] as? String ?: "")
            return BridgeResponse.success(content?.let { mapOf("content" to FirstlightWidget.toMap(it)) } ?: emptyMap())
        }
    }

    /** Widgets.TakeQueued {} -> {"presses"}, oldest first, emptying the queue. */
    class TakeQueued(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> =
            BridgeResponse.success(mapOf("presses" to FirstlightWidgetActionReceiver.takeAll(activity.applicationContext)))
    }
}
