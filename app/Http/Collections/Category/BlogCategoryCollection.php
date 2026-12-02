<?php

namespace App\Http\Collections\Category;

use App\Models\Category;

/**
 * Public fields for GET /api/blog-categories.
 * The record is a category whose usage includes posts. Image stays off this payload.
 */
final class BlogCategoryCollection
{
    private readonly Category $category;

    public function __construct(Category $category)
    {
        $this->category = $category;
    }

    /**
     * @return array{id: int, name: string, slug: string, description: string|null}
     */
    public function collect(): array
    {
        return [
            'id' => $this->category->id,
            'name' => $this->category->name,
            'slug' => $this->category->slug,
            'description' => $this->category->description,
        ];
    }
}
