import Foundation

/// Runs a widget button's PHP action in the app. iOS launches the app in the background to run a
/// LiveActivityIntent, so PHP boots here when the app is closed. When PHP can't start, the press is
/// queued and PHP takes the queue on the next launch.
enum FirstlightWidgetPresses {
    private static let resultPrefix = "widgets-result:"
    private static let runLock = NSLock()

    static func run(widget: String, action: String) async {
        let id = UUID().uuidString.lowercased()
        let at = Int(Date().timeIntervalSince1970 * 1000)
        let content = FirstlightWidgetStore.content(widget) ?? [:]
        let encoded = (try? JSONSerialization.data(withJSONObject: content))?.base64EncodedString() ?? ""

        let output: String? = await withCheckedContinuation { continuation in
            DispatchQueue.global(qos: .userInitiated).async {
                continuation.resume(returning: runLock.withLock {
                    NativePHPApp.runArtisan("widgets:run --widget=\(widget) --action=\(action) --id=\(id) --at=\(at) --content=\(encoded)", timeout: 10)
                })
            }
        }

        guard let output else {
            FirstlightWidgetStore.queue(widget: widget, action: action)
            return
        }

        guard let line = output.split(whereSeparator: \.isNewline).last(where: { $0.hasPrefix(resultPrefix) }),
              let data = line.dropFirst(resultPrefix.count).data(using: .utf8),
              let result = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              result["ran"] as? Bool == true else {
            DebugLogger.shared.log("⚡️ widgets: \(action) failed: \(output.suffix(300))")
            return
        }

        if let next = result["content"] as? [String: Any] {
            FirstlightWidgetStore.set(widget, next)
        }
    }
}

/// Bridge functions called from PHP through nativephp_call().
enum WidgetsFunctions {
    /// Widgets.Set {"id", "content"}
    class Set: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            guard let id = parameters["id"] as? String, !id.isEmpty, let content = parameters["content"] as? [String: Any],
                  content["title"] is String else {
                return BridgeResponse.error(code: "invalid_payload", message: "id and content are required")
            }
            FirstlightWidgetStore.set(id, content)
            return BridgeResponse.success(data: ["set": true])
        }
    }

    /// Widgets.Get {"id"} -> {"content"}
    class Get: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            var out: [String: Any] = [:]
            out["content"] = FirstlightWidgetStore.content(parameters["id"] as? String ?? "")
            return BridgeResponse.success(data: out)
        }
    }

    /// Widgets.TakeQueued {} -> {"presses"}, oldest first, emptying the queue.
    class TakeQueued: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            BridgeResponse.success(data: ["presses": FirstlightWidgetStore.takeAll()])
        }
    }
}
