<?php

namespace App\Http\Collections\Category;

use App\Models\Category;

/**
 * Public fields for GET /api/categories.
 */
final class CategoryCollection
{
    private readonly Category $category;

    public function __construct(Category $category)
    {
        $this->category = $category;
    }

    /**
     * @return array{id: int, name: string, slug: string, description: string|null, image: string|null}
     */
    public function collect(): array
    {
        return [
            'id' => $this->category->id,
            'name' => $this->category->name,
            'slug' => $this->category->slug,
            'description' => $this->category->description,
            'image' => $this->category->imageUrl(),
        ];
    }
}
