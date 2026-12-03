<?php

namespace App\Support;

/**
 * Приводит документ текстового блока к безопасному белому списку узлов и меток.
 */
final class RichText
{
    private const array BLOCK_NODES = ['paragraph', 'heading', 'bulletList', 'orderedList', 'listItem'];

    private const array MARKS = ['bold', 'italic', 'underline', 'strike', 'link'];

    private const int MAX_DEPTH = 6;

    private const int MAX_NODES = 2000;

    private int $nodes = 0;

    /**
     * @param  array<string, mixed>  $document
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public static function sanitize(array $document): array
    {
        $content = is_array($document['content'] ?? null) ? $document['content'] : [];

        return ['type' => 'doc', 'content' => (new self)->sanitizeNodes($content, 1)];
    }

    public static function isSafeHref(string $href): bool
    {
        return preg_match('/^(https?:\/\/|mailto:|tel:)/i', $href) === 1 && mb_strlen($href) <= 2048;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    private function sanitizeNodes(array $nodes, int $depth): array
    {
        $result = [];

        foreach ($nodes as $node) {
            if (! is_array($node) || $depth > self::MAX_DEPTH || ++$this->nodes > self::MAX_NODES) {
                continue;
            }

            $clean = $this->sanitizeNode($node, $depth);

            if ($clean !== null) {
                $result[] = $clean;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|null
     */
    private function sanitizeNode(array $node, int $depth): ?array
    {
        $type = $node['type'] ?? null;

        if ($type === 'hardBreak') {
            return ['type' => 'hardBreak'];
        }

        if ($type === 'text') {
            return $this->sanitizeText($node);
        }

        if (! in_array($type, self::BLOCK_NODES, true)) {
            return null;
        }

        $clean = ['type' => $type];

        if ($type === 'heading') {
            $clean['attrs'] = ['level' => in_array($node['attrs']['level'] ?? null, [2, 3], true) ? $node['attrs']['level'] : 2];
        }

        $clean['content'] = $this->sanitizeNodes(is_array($node['content'] ?? null) ? $node['content'] : [], $depth + 1);

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|null
     */
    private function sanitizeText(array $node): ?array
    {
        $text = $node['text'] ?? null;

        if (! is_string($text) || $text === '') {
            return null;
        }

        $clean = ['type' => 'text', 'text' => mb_substr($text, 0, 10000)];
        $marks = [];

        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            $markType = is_array($mark) ? ($mark['type'] ?? null) : null;

            if (! in_array($markType, self::MARKS, true) || isset($marks[$markType])) {
                continue;
            }

            if ($markType === 'link') {
                $href = $mark['attrs']['href'] ?? null;

                if (! is_string($href) || ! self::isSafeHref($href)) {
                    continue;
                }

                $marks[$markType] = ['type' => 'link', 'attrs' => ['href' => $href]];

                continue;
            }

            $marks[$markType] = ['type' => $markType];
        }

        if ($marks !== []) {
            $clean['marks'] = array_values($marks);
        }

        return $clean;
    }
}
