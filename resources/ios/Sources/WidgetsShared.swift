import AppIntents
import Foundation
import WidgetKit

/// Compiled into both the app and the widget extension: the content PHP set, the button presses
/// PHP has not run yet, and the intents a button performs.
///
/// Both live in the App Group named by FirstlightWidgetsAppGroup in each Info.plist, because the
/// extension draws the widgets and iOS may run a button's intent in either process.
enum FirstlightWidgetStore {
    static func kind(_ id: String) -> String { "dev.firstlightui.widgets.\(id)" }

    private static var defaults: UserDefaults {
        let group = Bundle.main.object(forInfoDictionaryKey: "FirstlightWidgetsAppGroup") as? String
        return group.flatMap { UserDefaults(suiteName: $0) } ?? .standard
    }

    private static let lock = NSLock()
    // Namespaced: other Firstlight plugins, such as Quick Controls, keep their own keys in the same App Group.
    private static let queueKey = "firstlight.widgets.queued-presses"
    private static let limit = 100

    /// The content in PHP's wire format (WidgetContent::toArray()), or nil before PHP set any.
    static func content(_ id: String) -> [String: Any]? {
        guard let data = defaults.data(forKey: "firstlight.widgets.content.\(id)") else { return nil }
        return try? JSONSerialization.jsonObject(with: data) as? [String: Any]
    }

    static func set(_ id: String, _ content: [String: Any]) {
        if let data = try? JSONSerialization.data(withJSONObject: content) { defaults.set(data, forKey: "firstlight.widgets.content.\(id)") }
        WidgetCenter.shared.reloadTimelines(ofKind: kind(id))
    }

    static func enqueue(_ entry: [String: Any]) {
        lock.withLock {
            var entries = defaults.array(forKey: queueKey) as? [[String: Any]] ?? []
            entries.append(entry)
            defaults.set(Array(entries.suffix(limit)), forKey: queueKey)
        }
    }

    static func takeAll() -> [[String: Any]] {
        lock.withLock {
            let entries = defaults.array(forKey: queueKey) as? [[String: Any]] ?? []
            defaults.removeObject(forKey: queueKey)
            return entries
        }
    }

    /// A press: in the app, run its PHP action now; in the extension, queue it for the app.
    static func press(widget: String, action: String) async {
        #if FIRSTLIGHT_WIDGETS_EXTENSION
        queue(widget: widget, action: action)
        #else
        await FirstlightWidgetPresses.run(widget: widget, action: action)
        #endif
    }

    static func queue(widget: String, action: String) {
        var entry: [String: Any] = ["id": UUID().uuidString.lowercased(), "widget": widget, "action": action,
                                    "at": Int(Date().timeIntervalSince1970 * 1000)]
        entry["content"] = content(widget)
        enqueue(entry)
    }
}

// Two intent types, because authenticationPolicy is static. LiveActivityIntent asks iOS to run
// the intent in the app's process, launched in the background, where PHP can run.

struct FirstlightWidgetButtonIntent: LiveActivityIntent {
    static let title: LocalizedStringResource = "Widget button"
    static let isDiscoverable = false
    static let authenticationPolicy: IntentAuthenticationPolicy = .alwaysAllowed

    @Parameter(title: "Widget") var widget: String
    @Parameter(title: "Action") var action: String

    init() {}
    init(widget: String, action: String) { self.widget = widget; self.action = action }

    func perform() async throws -> some IntentResult {
        await FirstlightWidgetStore.press(widget: widget, action: action)
        return .result()
    }
}

struct FirstlightWidgetUnlockedButtonIntent: LiveActivityIntent {
    static let title: LocalizedStringResource = "Widget button"
    static let isDiscoverable = false
    static let authenticationPolicy: IntentAuthenticationPolicy = .requiresAuthentication

    @Parameter(title: "Widget") var widget: String
    @Parameter(title: "Action") var action: String

    init() {}
    init(widget: String, action: String) { self.widget = widget; self.action = action }

    func perform() async throws -> some IntentResult {
        await FirstlightWidgetStore.press(widget: widget, action: action)
        return .result()
    }
}
