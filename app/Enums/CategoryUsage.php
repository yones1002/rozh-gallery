<?php

namespace App\Enums;

/**
 * Which public catalog lists include a category.
 * This is not the polymorphic owner stored in categorizables.
 */
enum CategoryUsage: string
{
    case Product = 'product';
    case Post = 'post';
    case Both = 'both';
}
