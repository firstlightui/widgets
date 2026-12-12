import AppIntents
import SwiftUI
import WidgetKit

/// What PHP set for one widget, read from the App Group. The extension runs no PHP: it draws this.
struct FirstlightWidgetContent {
    struct Row: Hashable { var label: String; var detail: String? }
    struct Button: Hashable { var id: String; var label: String; var unlock: Bool }

    var title: String
    var value: String?
    var subtitle: String?
    var rows: [Row]
    var isPrivate: Bool
    var lockedTitle: String?
    var lockedSubtitle: String?
    var progress: Double?
    var endsAt: Date?
    var icon: String?
    var color: String?
    var link: String?
    var buttons: [Button]

    init?(json: [String: Any]?) {
        guard let json, let title = json["title"] as? String, !title.isEmpty else { return nil }
        self.title = title
        value = json["value"] as? String
        subtitle = json["subtitle"] as? String
        rows = (json["rows"] as? [[String: Any]] ?? []).compactMap { raw in
            (raw["label"] as? String).map { Row(label: $0, detail: raw["detail"] as? String) }
        }
        isPrivate = json["private"] as? Bool ?? false
        lockedTitle = json["locked_title"] as? String
        lockedSubtitle = json["locked_subtitle"] as? String
        progress = (json["progress"] as? NSNumber)?.doubleValue
        endsAt = (json["ends_at"] as? NSNumber).map { Date(timeIntervalSince1970: $0.doubleValue) }
        icon = json["icon"] as? String
        color = json["color"] as? String
        link = json["link"] as? String
        buttons = (json["buttons"] as? [[String: Any]] ?? []).compactMap { raw in
            guard let id = raw["id"] as? String, let label = raw["label"] as? String else { return nil }
            return Button(id: id, label: label, unlock: raw["unlock"] as? Bool ?? false)
        }
    }

    var tint: Color {
        guard let color, color.count == 7, let value = Int(color.dropFirst(), radix: 16) else { return .accentColor }
        return Color(red: Double((value >> 16) & 0xFF) / 255, green: Double((value >> 8) & 0xFF) / 255, blue: Double(value & 0xFF) / 255)
    }

    /// A link with no host, so NativePHP's deep-link router keeps the path as the route.
    var url: URL? {
        guard let link, link.hasPrefix("/"), !link.hasPrefix("//") else { return nil }
        return URL(string: "firstlight-widget://" + link)
    }
}

struct FirstlightWidgetEntry: TimelineEntry {
    let date: Date
    let id: String
    let content: FirstlightWidgetContent?
}

/// One entry and no scheduled reloads: the app reloads the widget whenever PHP sets new content,
/// and the system keeps a countdown ticking on its own.
struct FirstlightWidgetProvider: TimelineProvider {
    let id: String

    func placeholder(in context: Context) -> FirstlightWidgetEntry {
        FirstlightWidgetEntry(date: .now, id: id, content: nil)
    }

    func getSnapshot(in context: Context, completion: @escaping (FirstlightWidgetEntry) -> Void) {
        completion(entry())
    }

    func getTimeline(in context: Context, completion: @escaping (Timeline<FirstlightWidgetEntry>) -> Void) {
        completion(Timeline(entries: [entry()], policy: .never))
    }

    private func entry() -> FirstlightWidgetEntry {
        FirstlightWidgetEntry(date: .now, id: id, content: FirstlightWidgetContent(json: FirstlightWidgetStore.content(id)))
    }
}

struct FirstlightWidgetView: View {
    let entry: FirstlightWidgetEntry

    @Environment(\.widgetFamily) private var family
    @Environment(\.redactionReasons) private var redaction

    private var isAccessory: Bool {
        [.accessoryRectangular, .accessoryInline, .accessoryCircular].contains(family)
    }

    var body: some View {
        Group {
            if let content = entry.content {
                layout(content)
            } else {
                empty
            }
        }
        .widgetURL(entry.content?.url)
        .containerBackground(for: .widget) {
            if isAccessory { Color.clear } else { Color(uiColor: .systemBackground) }
        }
    }

    /// Before the app set any content: the widget's name, so the gallery and a fresh widget show
    /// something real rather than invented data.
    private var empty: some View {
        Text("Open the app to fill this widget")
            .font(.caption)
            .foregroundStyle(.secondary)
            .multilineTextAlignment(.center)
    }

    /// The system hides privacy-sensitive content, such as on a locked iPhone's Lock Screen.
    private func hidden(_ content: FirstlightWidgetContent) -> Bool {
        content.isPrivate && redaction.contains(.privacy)
    }

    @ViewBuilder
    private func layout(_ content: FirstlightWidgetContent) -> some View {
        switch family {
        case .accessoryInline:
            if hidden(content) {
                Text(content.lockedTitle ?? content.title)
            } else {
                Text([content.title, content.value].compactMap { $0 }.joined(separator: " · "))
                    .privacySensitive(content.isPrivate)
            }
        case .accessoryCircular:
            ZStack {
                AccessoryWidgetBackground()
                if let progress = content.progress {
                    Gauge(value: progress) { Image(systemName: content.icon ?? "circle") }
                        .gaugeStyle(.accessoryCircularCapacity)
                } else {
                    Image(systemName: content.icon ?? "circle").font(.title2)
                }
            }
        case .accessoryRectangular:
            VStack(alignment: .leading, spacing: 1) {
                Label(content.title, systemImage: content.icon ?? "circle").font(.headline).lineLimit(1)
                if hidden(content) {
                    Text(content.lockedSubtitle ?? content.lockedTitle ?? "").lineLimit(2)
                } else {
                    details(content, compact: true).privacySensitive(content.isPrivate)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        case .systemMedium:
            HStack(alignment: .top, spacing: 12) {
                summary(content)
                VStack(alignment: .leading, spacing: 6) {
                    ForEach(content.rows, id: \.self) { row in
                        HStack {
                            Text(row.label).font(.caption).lineLimit(1)
                            Spacer(minLength: 4)
                            if let detail = row.detail { Text(detail).font(.caption.weight(.semibold)).lineLimit(1) }
                        }
                    }
                    .privacySensitive(content.isPrivate)
                    Spacer(minLength: 0)
                    buttons(content)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            }
        default:
            summary(content)
        }
    }

    private func summary(_ content: FirstlightWidgetContent) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Label(content.title, systemImage: content.icon ?? "circle")
                .font(.caption.weight(.semibold))
                .foregroundStyle(content.tint)
                .lineLimit(1)
            Spacer(minLength: 0)
            if hidden(content) {
                Text(content.lockedTitle ?? "").font(.headline).lineLimit(2)
                if let locked = content.lockedSubtitle { Text(locked).font(.caption).foregroundStyle(.secondary).lineLimit(2) }
            } else {
                details(content, compact: false).privacySensitive(content.isPrivate)
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .topLeading)
    }

    @ViewBuilder
    private func details(_ content: FirstlightWidgetContent, compact: Bool) -> some View {
        if let value = content.value {
            Text(value).font(compact ? .body.weight(.semibold) : .title2.weight(.bold)).lineLimit(1).minimumScaleFactor(0.7)
        }
        if let endsAt = content.endsAt, endsAt > .now {
            Text(timerInterval: .now...endsAt, countsDown: true).font(compact ? .caption : .subheadline.monospacedDigit()).lineLimit(1)
        }
        if let subtitle = content.subtitle {
            Text(subtitle).font(.caption).foregroundStyle(.secondary).lineLimit(compact ? 1 : 2)
        }
        if let progress = content.progress, !compact {
            ProgressView(value: progress).tint(content.tint)
        }
    }

    @ViewBuilder
    private func buttons(_ content: FirstlightWidgetContent) -> some View {
        if !content.buttons.isEmpty {
            HStack(spacing: 6) {
                ForEach(content.buttons, id: \.self) { button in
                    Group {
                        if button.unlock {
                            SwiftUI.Button(intent: FirstlightWidgetUnlockedButtonIntent(widget: entry.id, action: button.id)) { Text(button.label).lineLimit(1) }
                        } else {
                            SwiftUI.Button(intent: FirstlightWidgetButtonIntent(widget: entry.id, action: button.id)) { Text(button.label).lineLimit(1) }
                        }
                    }
                    .font(.caption.weight(.semibold))
                    .tint(content.tint)
                    .buttonStyle(.bordered)
                }
            }
        }
    }
}
