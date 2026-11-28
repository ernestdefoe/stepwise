<?php

namespace ErnestDefoe\Stepwise\Http;

use ErnestDefoe\Stepwise\GuideCard;
use Flarum\Discussion\Discussion;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Locale\TranslatorInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The /guides page as the server sends it: a title and the newest guides as
 * plain links, so search engines and readers without JavaScript get the
 * library too. The browser replaces it with forum/components/LibraryPage.
 */
class LibraryContent
{
    public const LIMIT = 50;

    public function __construct(
        private readonly UrlGenerator $url,
        private readonly SlugManager $slugs,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): Document
    {
        $title = (string) $this->translator->trans('ernestdefoe-stepwise.forum.library.title');
        $document->title = $title;
        $document->canonicalUrl = $this->url->to('forum')->route('stepwise.library');

        $cards = GuideCard::query()->whereVisibleTo(RequestUtil::getActor($request))
            ->with('post.discussion')
            ->orderByDesc('post_id')
            ->limit(self::LIMIT)
            ->get();

        $html = '<div class="container"><h1>'.e($title).'</h1><ul>';
        foreach ($cards as $card) {
            $discussion = $card->post?->discussion;
            if (! $discussion) {
                continue;
            }
            $href = $this->url->to('forum')->route('discussion', ['id' => $this->slugs->forResource(Discussion::class)->toSlug($discussion), 'near' => $card->post->number]);
            $html .= '<li><a href="'.e($href).'">'.e($card->title !== '' ? $card->title : $discussion->title).'</a></li>';
        }
        $document->content = $html.'</ul></div>';

        return $document;
    }
}
