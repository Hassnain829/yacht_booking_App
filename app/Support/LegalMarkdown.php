<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\StringContainerHelper;

/**
 * The legal pages' text (10.C.5): the admin writes simple Markdown and this turns it into safe HTML.
 *
 *  - Raw HTML is shown as text, never run (`html_input: escape`); `javascript:` and other unsafe links lose their
 *    address; pictures become their description (pages show no outside images — the CSP would block them anyway).
 *  - Headings are kept to two sizes: `#` and `##` become section headings (each listed under "On this page"), `###`
 *    and smaller become sub-headings. A section's anchor comes from its words ("Weather and safety" →
 *    #weather-and-safety) or from `{#name}` at the end of the heading, which keeps an existing link working when the
 *    words change ("## Weather and safety {#weather}" → #weather).
 *  - Tables scroll sideways on a phone instead of widening the page; links to other sites open a new tab.
 *  - `{name}` placeholders are replaced first by the Markdown given in `$tokens` (LegalPageService: the business
 *    details, the cancellation policies table); unknown ones are left as they are.
 */
final class LegalMarkdown
{
    /** A heading's own anchor: "{#weather}" at its end. */
    private const ANCHOR = '/\s*\{#([a-z][a-z0-9-]{0,39})\}\s*$/';

    /**
     * @param  array<string, string>  $tokens  placeholder name => Markdown to put in its place
     * @return array{html: HtmlString, toc: array<string, string>} the page's HTML and its sections (anchor => title)
     */
    public static function render(string $markdown, array $tokens = []): array
    {
        $source = preg_replace_callback('/\{([a-z_]{2,20})\}/', fn (array $m) => $tokens[$m[1]] ?? $m[0], $markdown) ?? $markdown;

        $toc = [];
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
            'table' => ['wrap' => ['enabled' => true, 'tag' => 'div', 'attributes' => ['class' => 'legal-table']]],
            'external_link' => [
                'internal_hosts' => array_values(array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()])),
                'open_in_new_window' => true,
                'nofollow' => 'external',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);
        $environment->addExtension(new StrikethroughExtension);
        $environment->addExtension(new AutolinkExtension);
        $environment->addExtension(new ExternalLinkExtension);
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) use (&$toc): void {
            $toc = self::tidy($event);
        });

        $html = (string) (new MarkdownConverter($environment))->convert($source);

        return ['html' => new HtmlString($html), 'toc' => $toc];
    }

    /**
     * Text from the database or Settings put into the Markdown as plain words: every character Markdown could read
     * as formatting is escaped, and line breaks become spaces.
     */
    public static function escape(string $text): string
    {
        $flat = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return preg_replace('/[\\\\`*_{}\[\]()<>#+\-.!|~&]/', '\\\\$0', $flat) ?? $flat;
    }

    /**
     * After parsing: headings get their size and anchor, pictures become their description.
     *
     * @return array<string, string> the sections (anchor => title)
     */
    private static function tidy(DocumentParsedEvent $event): array
    {
        $headings = [];
        $images = [];
        $walker = $event->getDocument()->walker();
        while ($step = $walker->next()) {
            $node = $step->getNode();
            if (! $step->isEntering()) {
                continue;
            }
            if ($node instanceof Heading) {
                $headings[] = $node;
            } elseif ($node instanceof Image) {
                $images[] = $node;
            }
        }

        foreach ($images as $image) {
            $image->replaceWith(new Text(StringContainerHelper::getChildText($image)));
        }

        $toc = [];
        $used = [];
        foreach ($headings as $heading) {
            $heading->setLevel($heading->getLevel() <= 2 ? 2 : 3);

            $anchor = null;
            $last = $heading->lastChild();
            if ($last instanceof Text && preg_match(self::ANCHOR, $last->getLiteral(), $m) === 1) {
                $anchor = $m[1];
                $last->setLiteral((string) preg_replace(self::ANCHOR, '', $last->getLiteral()));
            }
            $title = trim(StringContainerHelper::getChildText($heading));
            $anchor ??= rtrim(mb_substr(Str::slug($title), 0, 60), '-') ?: 'section';
            $id = $anchor;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $anchor.'-'.$n;
            }
            $used[$id] = true;
            $heading->data->set('attributes/id', $id);

            if ($heading->getLevel() === 2 && $title !== '') {
                $toc[$id] = $title;
            }
        }

        return $toc;
    }
}
