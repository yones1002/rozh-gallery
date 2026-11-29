<?php

namespace App\Models\Concerns;

use App\Support\Slug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Throwable;

trait GeneratesSlug
{
    public function save(array $options = []): bool
    {
        try {
            return parent::save($options);
        } catch (UniqueConstraintViolationException) {
            $this->discardUnsavedImageAfterFailedSave();

            throw ValidationException::withMessages([
                'slug' => __('validation.unique', ['attribute' => 'slug']),
            ]);
        } catch (Throwable $exception) {
            $this->discardUnsavedImageAfterFailedSave();

            throw $exception;
        }
    }

    /**
     * Category overrides this so a failed insert does not keep a newly stored public file.
     */
    protected function discardUnsavedImageAfterFailedSave(): void {}

    protected static function bootGeneratesSlug(): void
    {
        static::saving(function (Model $model): void {
            $slug = $model->getAttribute('slug');
            $name = $model->getAttribute('name');

            $prepared = Slug::prepare(
                is_string($slug) ? $slug : null,
                is_string($name) ? $name : null,
            );

            if ($prepared === '') {
                throw ValidationException::withMessages([
                    'slug' => __('validation.required', ['attribute' => 'slug']),
                ]);
            }

            $model->setAttribute('slug', $prepared);
        });
    }
}
