<?php

namespace App\Modules\Website\Services;

/** What link previews and search engines see for one page: plain strings, escaped when rendered. */
final class PageMeta
{
    public function __construct(
        public readonly string $title,
        public readonly ?string $description,
        public readonly string $url,
        public readonly string $siteName,
        public readonly ?string $image = null,
        public readonly bool $noindex = false,
        public readonly string $type = 'website',
    ) {}

    /** The tags for the page's <head>. Every value is HTML-escaped. */
    public function toHtml(): string
    {
        $tags = ['<title>'.e($this->title).'</title>'];
        if ($this->description !== null) {
            $tags[] = '<meta name="description" content="'.e($this->description).'">';
        }
        if ($this->noindex) {
            $tags[] = '<meta name="robots" content="noindex, nofollow">';

            return implode("\n", $tags)."\n";
        }
        $tags[] = '<link rel="canonical" href="'.e($this->url).'">';
        $og = [
            'og:type' => $this->type,
            'og:site_name' => $this->siteName,
            'og:title' => $this->title,
            'og:description' => $this->description,
            'og:url' => $this->url,
            'og:image' => $this->image,
        ];
        foreach (array_filter($og, fn ($v) => $v !== null && $v !== '') as $property => $content) {
            $tags[] = '<meta property="'.$property.'" content="'.e($content).'">';
        }
        $tags[] = '<meta name="twitter:card" content="'.($this->image ? 'summary_large_image' : 'summary').'">';

        return implode("\n", $tags)."\n";
    }
}
