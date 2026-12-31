# News articles

A webtrees 2.2 custom module that adds a home-page news block. Each article can show an optional picture from the tree’s media objects. The full article text stays on the home page.

Existing news articles remain in the core `news` table. The optional picture is stored in a separate table, so publication dates stay unchanged. The module works with any standard theme and does not depend on other custom modules. The source code contains no personal data.

![Sample block with invented data](docs/screenshot.png)

## Requirements

- webtrees 2.2
- PHP 8.3 or later

## Installation

1. Download the release ZIP, or clone this repository.
2. Unpack it so that the folder `webtrees-news-articles` sits directly in `modules_v4/`.
3. In the webtrees control panel, open **Modules** and enable **News articles**.
4. On the tree home page, add the **News articles** block.
5. After the new block is in place, hide or remove the built-in **News** block so the articles are not shown twice.

The first visit after enabling the module creates the side table for the optional pictures.

## Editing

Managers edit articles from the block: title, content, timestamp, and an optional media object from the same tree. Leave the picture empty for a text-only article. Private media stay hidden from visitors who may not see them.

An article can be limited to some languages – for a site in several languages, write one article per language. The block then shows only the articles for the language of the page. Without a choice, an article is shown in all languages.

The built-in news editor still works, but it cannot set the picture or the languages. Prefer this module’s editor once the block is active.

## Block settings

| Field | Purpose |
|---|---|
| Title | Card title. Empty: “News”. |
| Number of articles | How many articles are shown before “show more”. |

## License

GPL-3.0-or-later, the same license as webtrees.

---

## Deutsch

Dieses Modul ergänzt die Startseite um einen Neuigkeiten-Block. Zu jedem Beitrag kann ein Bild aus den Medien des Stammbaums gehören. Der volle Text bleibt auf der Startseite.

Die vorhandenen Beiträge bleiben in der News-Tabelle von webtrees. Das optionale Bild steht in einer eigenen Tabelle, damit sich das Veröffentlichungsdatum nicht ändert. Das Modul läuft mit jedem Standard-Theme. Das Beispielbild zeigt erfundene Beiträge.

**Installation:** Den Ordner `webtrees-news-articles` nach `modules_v4/` legen, das Modul unter **Module** aktivieren und den Block auf der Stammbaum-Startseite einfügen. Den bisherigen Block **Neuigkeiten** danach ausblenden. Voraussetzung: webtrees 2.2 und PHP 8.3 oder neuer.
