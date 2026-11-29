<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

trait ReportsCatalogValidation
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return parent::handleRecordCreation($data);
        } catch (ValidationException $exception) {
            $this->throwAsFormError($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (ValidationException $exception) {
            $this->throwAsFormError($exception);
        }
    }

    protected function throwAsFormError(ValidationException $exception): never
    {
        $statePath = $this->form->getStatePath();
        $messages = [];

        foreach ($exception->errors() as $key => $errors) {
            $field = filled($statePath) ? "{$statePath}.{$key}" : $key;
            $messages[$field] = $errors;
        }

        throw ValidationException::withMessages($messages);
    }
}
