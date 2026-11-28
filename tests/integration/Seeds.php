<?php

namespace ErnestDefoe\Stepwise\Tests\integration;

use ErnestDefoe\Stepwise\Index\Indexer;

/** Shared seeds: guides stored the way the parser stores them, then indexed by the real Indexer. */
trait Seeds
{
    protected static function stored(string $body): string
    {
        return '<r><GUIDE><s>[guide]</s>'.htmlspecialchars($body, ENT_XML1).'<e>[/guide]</e></GUIDE></r>';
    }

    protected static function guide(string $title, string $extra = ''): string
    {
        return "title: $title\n$extra\n\n[tools]\nDrywall saw\n[/tools]\n\n[materials]\n250 g spackle\n[/materials]\n\n[steps]\nPrepare [15m]:\nCut it square.\nFill [45m]:\nFill it.\nSand it.\n[/steps]";
    }

    /** @param list<int> $postIds */
    protected function index(array $postIds): void
    {
        $indexer = $this->app()->getContainer()->make(Indexer::class);
        foreach ($postIds as $id) {
            $indexer->sync($id, (string) $this->database()->table('posts')->where('id', $id)->value('content'));
        }
    }

    /** A GET whose query string reaches the handler: the test client does not parse one from the path. */
    protected function get(string $uri, ?int $as = null): \Psr\Http\Message\ServerRequestInterface
    {
        [$path, $query] = array_pad(explode('?', $uri, 2), 2, '');
        parse_str($query, $params);

        return $this->request('GET', $path, $as ? ['authenticatedAs' => $as] : [])->withQueryParams($params);
    }

    /** A guest's write: CSRF waived, so what answers is the endpoint's own rule, not the token check. */
    protected function asGuest(\Psr\Http\Message\ServerRequestInterface $request): \Psr\Http\Message\ServerRequestInterface
    {
        return $request->withAttribute('bypassCsrfToken', true);
    }

    /** @return array<string, mixed> */
    protected function json(\Psr\Http\Message\ResponseInterface $response, int $status = 200): array
    {
        $body = (string) $response->getBody();
        $this->assertSame($status, $response->getStatusCode(), $body);

        return json_decode($body, true) ?? [];
    }
}
