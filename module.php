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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\RequestHandlers\TreePage;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleBlockInterface;
use Fisharebest\Webtrees\Module\ModuleBlockTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\HtmlService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function max;
use function min;
use function redirect;
use function str_starts_with;
use function trim;
use function view;

require_once __DIR__ . '/src/NewsArticles.php';

/**
 * Home-page news block. Articles stay in the core news table.
 * An optional picture is stored separately so publication dates stay unchanged.
 */
return new class extends AbstractModule implements ModuleCustomInterface, ModuleBlockInterface {
    use ModuleCustomTrait;
    use ModuleBlockTrait;

    public function title(): string
    {
        return I18N::translate('News articles');
    }

    public function description(): string
    {
        return I18N::translate('Family news with an optional picture from the tree’s media.');
    }

    public function customModuleAuthorName(): string
    {
        return 'ANusselt';
    }

    public function customModuleVersion(): string
    {
        return '1.0.0';
    }

    public function customModuleSupportUrl(): string
    {
        return 'https://github.com/ANusselt/webtrees-news-articles';
    }

    public function customModuleLatestVersionUrl(): string
    {
        return 'https://raw.githubusercontent.com/ANusselt/webtrees-news-articles/main/latest-version.txt';
    }

    public function resourcesFolder(): string
    {
        return __DIR__ . '/resources/';
    }

    public function boot(): void
    {
        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
        NewsArticles::ensureSchema();
    }

    public function customTranslations(string $language): array
    {
        if ($language !== 'de' && !str_starts_with($language, 'de-') && !str_starts_with($language, 'de_')) {
            return [];
        }

        return [
            'News articles' => 'Neuigkeiten',
            'Family news with an optional picture from the tree’s media.' => 'Familiennachrichten mit optionalem Bild aus den Medien des Stammbaums.',
            'Picture' => 'Bild',
            'Choose a media object from this tree. Leave empty for no picture. Private media stay hidden from visitors who may not see them.' => 'Ein Medienobjekt aus diesem Stammbaum wählen. Leer lassen, wenn kein Bild erscheinen soll. Private Medien bleiben für Besucher unsichtbar, die sie nicht sehen dürfen.',
            'If empty, the block title is “News”.' => 'Leer: Als Titel erscheint „Neuigkeiten“.',
            'Number of articles' => 'Anzahl der Beiträge',
            'Further articles stay hidden until “show more”.' => 'Weitere Beiträge bleiben hinter „mehr anzeigen“ verborgen.',
            'Languages' => 'Sprachen',
            'If no language is selected, the article is shown in all languages.' => 'Ist keine Sprache gewählt, erscheint der Beitrag in allen Sprachen.',
        ];
    }

    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $title = trim($this->getBlockSetting($block_id, 'title'));
        $limit = (int) $this->getBlockSetting($block_id, 'limit', '5');
        $limit = max(1, min(50, $limit === 0 ? 5 : $limit));

        $css_file = $this->resourcesFolder() . 'css/news.css';
        $css      = is_readable($css_file) ? (string) file_get_contents($css_file) : '';

        $content = view($this->name() . '::list', [
            'articles' => NewsArticles::articles($tree),
            'block_id' => $block_id,
            'css'      => $css,
            'limit'    => $limit,
            'module'   => $this->name(),
            'tree'     => $tree,
        ]);

        if ($context !== ModuleBlockInterface::CONTEXT_EMBED) {
            return view('modules/block-template', [
                'block'      => Str::kebab($this->name()),
                'id'         => $block_id,
                'config_url' => $this->configUrl($tree, $context, $block_id),
                'title'      => e($title !== '' ? $title : I18N::translate('News')),
                'content'    => $content,
            ]);
        }

        return $content;
    }

    public function loadAjax(): bool
    {
        return false;
    }

    public function isUserBlock(): bool
    {
        return false;
    }

    public function isTreeBlock(): bool
    {
        return true;
    }

    public function editBlockConfiguration(Tree $tree, int $block_id): string
    {
        $limit = (int) $this->getBlockSetting($block_id, 'limit', '5');

        return view($this->name() . '::config', [
            'limit' => $limit > 0 ? $limit : 5,
            'title' => $this->getBlockSetting($block_id, 'title'),
        ]);
    }

    public function saveBlockConfiguration(ServerRequestInterface $request, int $block_id): void
    {
        $body  = Validator::parsedBody($request);
        $limit = $body->integer('limit', 5);

        $this->setBlockSetting($block_id, 'title', trim($body->string('title')));
        $this->setBlockSetting($block_id, 'limit', (string) max(1, min(50, $limit)));
    }

    public function getEditNewsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();

        if (!Auth::isManager($tree)) {
            throw new HttpAccessDeniedException();
        }

        $news_id = Validator::queryParams($request)->integer('news_id', 0);
        $row     = NewsArticles::find($tree, $news_id);

        if ($news_id !== 0 && $row === null) {
            throw new HttpNotFoundException(I18N::translate('%s does not exist.', 'news_id:' . $news_id));
        }

        $media = $row !== null && $row->media instanceof Media ? $row->media : null;

        return $this->viewResponse($this->name() . '::edit', [
            'body'      => $row->body ?? '',
            'languages' => $row->languages ?? [],
            'media'     => $media,
            'module'    => $this->name(),
            'news_id'   => $news_id,
            'subject'   => $row->subject ?? '',
            'title'     => $this->title(),
            'tree'      => $tree,
            'updated'   => NewsArticles::stampForForm($row),
        ]);
    }

    public function postEditNewsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();

        if (!Auth::isManager($tree)) {
            throw new HttpAccessDeniedException();
        }

        $html_service = Registry::container()->get(HtmlService::class);
        $news_id      = Validator::queryParams($request)->integer('news_id', 0);
        $subject      = $html_service->sanitize(Validator::parsedBody($request)->string('subject'));
        $body         = $html_service->sanitize(Validator::parsedBody($request)->string('body'));
        $media_xref   = Validator::parsedBody($request)->string('media_xref');
        $use_current  = Validator::parsedBody($request)->boolean('use-current-timestamp', false);
        $timestamp    = Validator::parsedBody($request)->string('timestamp');
        $languages    = NewsArticles::joinLanguages(Validator::parsedBody($request)->list('languages'));

        if ($news_id !== 0 && NewsArticles::find($tree, $news_id) === null) {
            throw new HttpNotFoundException(I18N::translate('%s does not exist.', 'news_id:' . $news_id));
        }

        NewsArticles::save(
            $tree,
            $news_id,
            $subject,
            $body,
            NewsArticles::stampFromForm($timestamp, $use_current),
            $media_xref,
            $languages,
        );

        return redirect(route(TreePage::class, ['tree' => $tree->name()]));
    }

    public function postDeleteNewsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree    = Validator::attributes($request)->tree();
        $news_id = Validator::queryParams($request)->integer('news_id');

        if (!Auth::isManager($tree)) {
            throw new HttpAccessDeniedException();
        }

        NewsArticles::delete($tree, $news_id);

        return redirect(route(TreePage::class, ['tree' => $tree->name()]));
    }
};
