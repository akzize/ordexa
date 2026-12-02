<?php

namespace App\Modules\Content;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Server-side schema for editor documents (BlockNote JSON, schema version 1).
 *
 * Only the block types the editor offers are accepted, with typed props; unknown
 * props are dropped, anything else that doesn't fit is rejected. Links may only use
 * http(s) or mailto, and images must point at an upload the caller accepts (the
 * resolver), so stored documents never reference remote resources. The result also
 * carries the extracted plain text and the referenced file ids.
 */
final class BlockDocument
{
    public const SCHEMA_VERSION = 1;

    public const MAX_BLOCKS = 2000;

    public const MAX_DEPTH = 6;

    private const MAX_TEXT = 50000;

    private const MAX_URL = 2048;

    public const COLORS = ['default', 'gray', 'brown', 'red', 'orange', 'yellow', 'green', 'blue', 'purple', 'pink'];

    private const ALIGNMENTS = ['left', 'center', 'right', 'justify'];

    private const STYLE_FLAGS = ['bold', 'italic', 'underline', 'strike', 'code'];

    private const LINK_SCHEMES = ['http', 'https', 'mailto'];

    /** Block type => whether it holds inline content, and its allowed props. */
    private const TYPES = [
        'paragraph' => ['inline' => true, 'props' => ['textColor', 'backgroundColor', 'textAlignment']],
        'heading' => ['inline' => true, 'props' => ['textColor', 'backgroundColor', 'textAlignment', 'level']],
        'quote' => ['inline' => true, 'props' => ['textColor', 'backgroundColor']],
        'bulletListItem' => ['inline' => true, 'props' => ['textColor', 'backgroundColor', 'textAlignment']],
        'numberedListItem' => ['inline' => true, 'props' => ['textColor', 'backgroundColor', 'textAlignment', 'start']],
        'checkListItem' => ['inline' => true, 'props' => ['textColor', 'backgroundColor', 'textAlignment', 'checked']],
        'codeBlock' => ['inline' => true, 'props' => ['language']],
        'divider' => ['inline' => false, 'props' => []],
        'image' => ['inline' => false, 'props' => ['textAlignment', 'backgroundColor', 'name', 'url', 'caption', 'showPreview', 'previewWidth']],
    ];

    private int $count = 0;

    /** @var list<string> */
    private array $lines = [];

    /** @var array<int, true> */
    private array $fileIds = [];

    /**
     * @param  Closure(string): ?int  $resolveImage  file id for an accepted image URL, null to reject it
     */
    private function __construct(private readonly Closure $resolveImage) {}

    /**
     * @param  array<mixed>  $blocks
     * @param  Closure(string): ?int  $resolveImage
     * @return array{blocks: list<array<string, mixed>>, text: string, fileIds: list<int>}
     *
     * @throws ValidationException
     */
    public static function normalize(array $blocks, Closure $resolveImage): array
    {
        $document = new self($resolveImage);
        $normalized = $document->blocks($blocks, 1);

        return [
            'blocks' => $normalized,
            'text' => trim(implode("\n", array_filter($document->lines, fn (string $line): bool => $line !== ''))),
            'fileIds' => array_keys($document->fileIds),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function blocks(mixed $blocks, int $depth): array
    {
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            $this->fail('content.errors.shape');
        }

        if ($blocks !== [] && $depth > self::MAX_DEPTH) {
            $this->fail('content.errors.too_deep', ['max' => self::MAX_DEPTH]);
        }

        return array_map(fn (mixed $block): array => $this->block($block, $depth), $blocks);
    }

    /**
     * @return array<string, mixed>
     */
    private function block(mixed $block, int $depth): array
    {
        if (++$this->count > self::MAX_BLOCKS) {
            $this->fail('content.errors.too_large', ['max' => self::MAX_BLOCKS]);
        }

        if (! is_array($block) || ! is_string($block['id'] ?? null) || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $block['id'])) {
            $this->fail('content.errors.shape');
        }

        $type = $block['type'] ?? null;

        if (! is_string($type) || ! isset(self::TYPES[$type])) {
            $this->fail('content.errors.block_type', ['type' => is_string($type) ? mb_substr($type, 0, 40) : '?']);
        }

        $spec = self::TYPES[$type];
        $props = $this->props($type, $spec['props'], $block['props'] ?? []);
        $normalized = ['id' => $block['id'], 'type' => $type, 'props' => $props];

        if ($spec['inline']) {
            [$normalized['content'], $text] = $this->inline($block['content'] ?? []);
            $this->lines[] = $text;
        } elseif ($type === 'image') {
            $this->lines[] = (string) ($props['caption'] ?? '');
        }

        $normalized['children'] = $this->blocks($block['children'] ?? [], $depth + 1);

        return $normalized;
    }

    /**
     * @param  list<string>  $allowed
     * @return array<string, mixed>
     */
    private function props(string $type, array $allowed, mixed $props): array
    {
        if (! is_array($props)) {
            $this->fail('content.errors.shape');
        }

        $result = [];

        foreach ($allowed as $name) {
            if (! array_key_exists($name, $props)) {
                continue;
            }

            $value = $props[$name];

            $result[$name] = match ($name) {
                'textColor', 'backgroundColor' => $this->oneOf($value, self::COLORS),
                'textAlignment' => $this->oneOf($value, self::ALIGNMENTS),
                'level' => $this->integer($value, 1, 6),
                'start' => $value === null ? null : $this->integer($value, 1, 1_000_000),
                'checked', 'showPreview' => $this->boolean($value),
                'language' => $this->string($value, 40, '/^[A-Za-z0-9+#._-]*$/'),
                'name' => $this->string($value, 255),
                'caption' => $this->string($value, 1000),
                'previewWidth' => $value === null ? null : $this->integer($value, 1, 4000),
                'url' => $this->imageUrl($value),
                default => null,
            };
        }

        return $result;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: string}
     */
    private function inline(mixed $content): array
    {
        if (! is_array($content) || ! array_is_list($content)) {
            $this->fail('content.errors.shape');
        }

        $nodes = [];
        $text = '';

        foreach ($content as $node) {
            if (! is_array($node)) {
                $this->fail('content.errors.shape');
            }

            if (($node['type'] ?? null) === 'link') {
                $href = $this->string($node['href'] ?? null, self::MAX_URL);
                $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));

                if (! in_array($scheme, self::LINK_SCHEMES, true)) {
                    $this->fail('content.errors.link_url');
                }

                [$children, $linkText] = $this->inline($node['content'] ?? []);

                if (array_filter($children, fn (array $child): bool => $child['type'] !== 'text') !== []) {
                    $this->fail('content.errors.shape');
                }

                $nodes[] = ['type' => 'link', 'href' => $href, 'content' => $children];
                $text .= $linkText;

                continue;
            }

            if (($node['type'] ?? null) !== 'text') {
                $this->fail('content.errors.shape');
            }

            $value = $this->string($node['text'] ?? null, self::MAX_TEXT);
            $nodes[] = ['type' => 'text', 'text' => $value, 'styles' => $this->styles($node['styles'] ?? [])];
            $text .= $value;
        }

        return [$nodes, $text];
    }

    /**
     * @return array<string, bool|string>
     */
    private function styles(mixed $styles): array
    {
        if (! is_array($styles)) {
            $this->fail('content.errors.shape');
        }

        $result = [];

        foreach ($styles as $name => $value) {
            if (in_array($name, self::STYLE_FLAGS, true)) {
                if ($value === true) {
                    $result[$name] = true;
                }
            } elseif ($name === 'textColor' || $name === 'backgroundColor') {
                $result[$name] = $this->oneOf($value, self::COLORS);
            }
        }

        return $result;
    }

    private function imageUrl(mixed $value): string
    {
        $url = $this->string($value, self::MAX_URL);

        // An image block whose upload hasn't finished has no URL yet.
        if ($url === '') {
            return '';
        }

        $fileId = ($this->resolveImage)($url);

        if ($fileId === null) {
            $this->fail('content.errors.image_url');
        }

        $this->fileIds[$fileId] = true;

        return $url;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function oneOf(mixed $value, array $allowed): string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            $this->fail('content.errors.shape');
        }

        return $value;
    }

    private function integer(mixed $value, int $min, int $max): int
    {
        // Numbers read from the DOM may arrive as whole floats.
        if (! (is_int($value) || (is_float($value) && floor($value) === $value)) || $value < $min || $value > $max) {
            $this->fail('content.errors.shape');
        }

        return (int) $value;
    }

    private function boolean(mixed $value): bool
    {
        if (! is_bool($value)) {
            $this->fail('content.errors.shape');
        }

        return $value;
    }

    private function string(mixed $value, int $max, ?string $pattern = null): string
    {
        if (! is_string($value) || mb_strlen($value) > $max || ($pattern !== null && ! preg_match($pattern, $value))) {
            $this->fail('content.errors.shape');
        }

        return $value;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function fail(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['blocks' => __($key, $replace)]);
    }
}
