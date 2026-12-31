<?php

/**
 * webtrees-news-articles
 * Copyright (C) 2026 ANusselt
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace ANusselt\Webtrees\Module\NewsArticles;

use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Localization\Locale\LocaleInterface;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;

use function array_intersect;
use function array_map;
use function array_values;
use function explode;
use function gmdate;
use function implode;
use function in_array;
use function preg_replace;
use function strtoupper;
use function trim;

/**
 * News rows stay in the core table. The optional picture lives in a side table.
 */
final class NewsArticles
{
    public const string TABLE = 'news_article';

    public static function ensureSchema(): void
    {
        if (DB::schema()->hasTable(self::TABLE)) {
            if (!DB::schema()->hasColumn(self::TABLE, 'languages')) {
                DB::schema()->table(self::TABLE, static function (Blueprint $table): void {
                    $table->string('languages', 255)->default('');
                });
                self::restoreTransaction();
            }

            return;
        }

        DB::schema()->create(self::TABLE, static function (Blueprint $table): void {
            $table->integer('news_id');
            $table->integer('gedcom_id');
            $table->string('media_xref', 20)->nullable();
            // Comma-separated language tags; empty means all languages.
            $table->string('languages', 255)->default('');

            $table->primary('news_id');
            $table->index(['gedcom_id']);

            $table->foreign('news_id')->references('news_id')->on('news')->cascadeOnDelete();
            $table->foreign('gedcom_id')->references('gedcom_id')->on('gedcom')->cascadeOnDelete();
        });

        self::restoreTransaction();
    }

    /**
     * MySQL/MariaDB commit implicitly on CREATE and ALTER TABLE. Laravel still thinks the
     * request transaction is open, so restore the PDO transaction before commit.
     */
    private static function restoreTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
    }

    /**
     * @return Collection<int,object>
     */
    public static function articles(Tree $tree): Collection
    {
        self::ensureSchema();

        $media_by_id     = [];
        $languages_by_id = [];
        foreach (DB::table(self::TABLE)->where('gedcom_id', '=', $tree->id())->get() as $meta) {
            $media_by_id[(int) $meta->news_id]     = (string) ($meta->media_xref ?? '');
            $languages_by_id[(int) $meta->news_id] = self::splitLanguages((string) $meta->languages);
        }

        $language = I18N::languageTag();

        return DB::table('news')
            ->where('gedcom_id', '=', $tree->id())
            ->orderByDesc('updated')
            ->get()
            // Only the articles for the current language - none chosen means all languages.
            ->filter(static function (object $row) use ($languages_by_id, $language): bool {
                $languages = $languages_by_id[(int) $row->news_id] ?? [];

                return $languages === [] || in_array($language, $languages, true);
            })
            ->values()
            ->map(static function (object $row) use ($tree, $media_by_id): object {
                $row->updated    = Registry::timestampFactory()->fromString((string) $row->updated);
                $row->media_xref = self::normalizeXref($media_by_id[(int) $row->news_id] ?? '');
                $row->media      = self::visibleMedia($tree, $row->media_xref);

                return $row;
            });
    }

    public static function find(Tree $tree, int $news_id): ?object
    {
        if ($news_id === 0) {
            return null;
        }

        $row = DB::table('news')
            ->where('news_id', '=', $news_id)
            ->where('gedcom_id', '=', $tree->id())
            ->first();

        if ($row === null) {
            return null;
        }

        self::ensureSchema();

        $row->media_xref = self::mediaXref($tree, $news_id);
        $row->media      = self::media($tree, $row->media_xref);
        $row->languages  = self::splitLanguages((string) (DB::table(self::TABLE)
            ->where('news_id', '=', $news_id)
            ->where('gedcom_id', '=', $tree->id())
            ->value('languages') ?? ''));

        return $row;
    }

    public static function mediaXref(Tree $tree, int $news_id): string
    {
        self::ensureSchema();

        $xref = DB::table(self::TABLE)
            ->where('news_id', '=', $news_id)
            ->where('gedcom_id', '=', $tree->id())
            ->value('media_xref');

        return self::normalizeXref((string) ($xref ?? ''));
    }

    public static function media(Tree $tree, string $xref): ?Media
    {
        $xref = self::normalizeXref($xref);
        if ($xref === '') {
            return null;
        }

        $media = Registry::mediaFactory()->make($xref, $tree);

        return $media instanceof Media ? $media : null;
    }

    public static function visibleMedia(Tree $tree, string $xref): ?Media
    {
        $media = self::media($tree, $xref);
        if ($media === null || !$media->canShow()) {
            return null;
        }

        return $media;
    }

    /**
     * @return list<string>
     */
    public static function splitLanguages(string $languages): array
    {
        return $languages === '' ? [] : explode(',', $languages);
    }

    /**
     * Only languages this site offers, as a comma-separated list.
     *
     * @param array<string> $languages
     */
    public static function joinLanguages(array $languages): string
    {
        $active = array_map(static fn (LocaleInterface $locale): string => $locale->languageTag(), I18N::activeLocales());

        return implode(',', array_values(array_intersect($languages, $active)));
    }

    public static function normalizeXref(string $xref): string
    {
        $xref = strtoupper(trim($xref, " \t@"));
        $xref = (string) preg_replace('/[^A-Z0-9:_-]/', '', $xref);

        return $xref;
    }

    public static function save(
        Tree $tree,
        int $news_id,
        string $subject,
        string $body,
        string $updated,
        string $media_xref,
        string $languages = '',
    ): int {
        self::ensureSchema();

        $stamp = $updated;
        $xref  = self::normalizeXref($media_xref);

        if ($xref !== '' && self::media($tree, $xref) === null) {
            $xref = '';
        }

        if ($news_id !== 0) {
            DB::table('news')
                ->where('news_id', '=', $news_id)
                ->where('gedcom_id', '=', $tree->id())
                ->update([
                    'body'    => $body,
                    'subject' => $subject,
                    'updated' => $stamp,
                ]);
        } else {
            $news_id = (int) DB::table('news')->insertGetId([
                'body'      => $body,
                'subject'   => $subject,
                'gedcom_id' => $tree->id(),
                'updated'   => $stamp,
            ]);
        }

        if ($xref === '' && $languages === '') {
            DB::table(self::TABLE)
                ->where('news_id', '=', $news_id)
                ->where('gedcom_id', '=', $tree->id())
                ->delete();

            return $news_id;
        }

        DB::table(self::TABLE)->updateOrInsert(
            [
                'news_id'   => $news_id,
                'gedcom_id' => $tree->id(),
            ],
            [
                'media_xref' => $xref === '' ? null : $xref,
                'languages'  => $languages,
            ],
        );

        return $news_id;
    }

    public static function delete(Tree $tree, int $news_id): void
    {
        self::ensureSchema();

        DB::table(self::TABLE)
            ->where('news_id', '=', $news_id)
            ->where('gedcom_id', '=', $tree->id())
            ->delete();

        DB::table('news')
            ->where('news_id', '=', $news_id)
            ->where('gedcom_id', '=', $tree->id())
            ->delete();
    }

    public static function stampFromForm(string $timestamp, bool $use_current): string
    {
        if ($use_current) {
            return gmdate('Y-m-d H:i:s');
        }

        $timezone = new DateTimeZone(Auth::user()->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC'));
        $utc      = new DateTimeZone('UTC');

        foreach (['Y-m-d\\TH:i:s', 'Y-m-d\\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $timestamp, $timezone);
            if ($parsed instanceof DateTimeImmutable) {
                return $parsed->setTimezone($utc)->format('Y-m-d H:i:s');
            }
        }

        return gmdate('Y-m-d H:i:s');
    }

    public static function stampForForm(?object $row): string
    {
        $timezone = new DateTimeZone(Auth::user()->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC'));
        $utc      = new DateTimeZone('UTC');

        if ($row === null) {
            return Registry::timestampFactory()->now(Auth::user())->format('Y-m-d\\TH:i:s');
        }

        $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row->updated, $utc);
        if (!$parsed instanceof DateTimeImmutable) {
            return Registry::timestampFactory()->now(Auth::user())->format('Y-m-d\\TH:i:s');
        }

        return $parsed->setTimezone($timezone)->format('Y-m-d\\TH:i:s');
    }
}
