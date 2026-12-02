<?php

namespace App\Http\Collections\Tag;

use App\Models\Tag;

/**
 * Public fields for GET /api/tags.
 */
final class TagCollection
{
    private readonly Tag $tag;

    public function __construct(Tag $tag)
    {
        $this->tag = $tag;
    }

    /**
     * @return array{id: int, name: string, slug: string}
     */
    public function collect(): array
    {
        return [
            'id' => $this->tag->id,
            'name' => $this->tag->name,
            'slug' => $this->tag->slug,
        ];
    }
}
