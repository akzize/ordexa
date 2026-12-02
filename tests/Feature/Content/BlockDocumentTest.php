<?php

use App\Modules\Content\BlockDocument;
use Illuminate\Validation\ValidationException;

function paragraphBlock(string $text, array $extra = []): array
{
    return ['id' => 'p'.md5($text), 'type' => 'paragraph', 'props' => ['textColor' => 'default'], 'content' => [['type' => 'text', 'text' => $text, 'styles' => []]], 'children' => [], ...$extra];
}

function normalizeBlocks(array $blocks, ?Closure $images = null): array
{
    return BlockDocument::normalize($blocks, $images ?? fn (string $url): ?int => null);
}

test('accepts the editor blocks, drops unknown props and extracts text', function () {
    $result = normalizeBlocks([
        ['id' => 'h1', 'type' => 'heading', 'props' => ['level' => 2, 'isToggleable' => false, 'surprise' => 'x'], 'content' => [
            ['type' => 'text', 'text' => 'Déploiement ', 'styles' => ['bold' => true, 'unknown' => true]],
            ['type' => 'link', 'href' => 'https://example.test/runbook', 'content' => [['type' => 'text', 'text' => 'runbook', 'styles' => []]]],
        ], 'children' => []],
        paragraphBlock('Étape 1', ['children' => [paragraphBlock('nested')]]),
        ['id' => 'c1', 'type' => 'codeBlock', 'props' => ['language' => 'php'], 'content' => [['type' => 'text', 'text' => 'echo 1;', 'styles' => []]], 'children' => []],
        ['id' => 'd1', 'type' => 'divider', 'props' => [], 'children' => []],
    ]);

    expect($result['blocks'][0]['props'])->toBe(['level' => 2])
        ->and($result['blocks'][0]['content'][0]['styles'])->toBe(['bold' => true])
        ->and($result['blocks'][1]['children'][0]['content'][0]['text'])->toBe('nested')
        ->and($result['text'])->toBe("Déploiement runbook\nÉtape 1\nnested\necho 1;")
        ->and($result['fileIds'])->toBe([]);
});

test('rejects unsupported blocks, unsafe links and malformed values', function (array $block) {
    expect(fn () => normalizeBlocks([$block]))->toThrow(ValidationException::class);
})->with([
    'unknown block type' => [['id' => 't1', 'type' => 'table', 'props' => [], 'content' => [], 'children' => []]],
    'javascript link' => [['id' => 'l1', 'type' => 'paragraph', 'props' => [], 'content' => [['type' => 'link', 'href' => 'javascript:alert(1)', 'content' => []]], 'children' => []]],
    'data link' => [['id' => 'l2', 'type' => 'paragraph', 'props' => [], 'content' => [['type' => 'link', 'href' => 'data:text/html,x', 'content' => []]], 'children' => []]],
    'unknown inline node' => [['id' => 'm1', 'type' => 'paragraph', 'props' => [], 'content' => [['type' => 'mention', 'user' => 1]], 'children' => []]],
    'bad colour' => [['id' => 'k1', 'type' => 'paragraph', 'props' => ['textColor' => 'red; background:url(x)'], 'content' => [], 'children' => []]],
    'heading level' => [['id' => 'h9', 'type' => 'heading', 'props' => ['level' => 9], 'content' => [], 'children' => []]],
    'missing id' => [['type' => 'paragraph', 'props' => [], 'content' => [], 'children' => []]],
    'html in id' => [['id' => '<img>', 'type' => 'paragraph', 'props' => [], 'content' => [], 'children' => []]],
]);

test('images must resolve to an accepted upload', function () {
    $image = fn (string $url) => ['id' => 'i1', 'type' => 'image', 'props' => ['url' => $url, 'caption' => 'Screenshot', 'previewWidth' => 512.0], 'children' => []];
    $resolver = fn (string $url): ?int => $url === '/w/1/files/7' ? 7 : null;

    $result = normalizeBlocks([$image('/w/1/files/7')], $resolver);
    expect($result['fileIds'])->toBe([7])
        ->and($result['blocks'][0]['props']['previewWidth'])->toBe(512)
        ->and($result['text'])->toBe('Screenshot');

    expect(fn () => normalizeBlocks([$image('https://evil.test/pixel.png')], $resolver))->toThrow(ValidationException::class)
        ->and(normalizeBlocks([$image('')], $resolver)['fileIds'])->toBe([]);
});

test('nesting depth and block count are bounded', function () {
    $deep = paragraphBlock('leaf');
    for ($i = 0; $i < BlockDocument::MAX_DEPTH; $i++) {
        $deep = paragraphBlock("level {$i}", ['children' => [$deep]]);
    }

    expect(fn () => normalizeBlocks([$deep]))->toThrow(ValidationException::class);

    $many = array_map(fn (int $i): array => paragraphBlock("p{$i}"), range(1, BlockDocument::MAX_BLOCKS + 1));
    expect(fn () => normalizeBlocks($many))->toThrow(ValidationException::class);
});
