<?php

namespace App\Support\Repositories\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 */
interface RepositoryInterface
{
    /** @return TModel|null */
    public function find(int $id): ?Model;

    /** @return TModel */
    public function findOrFail(int $id): Model;

    /** @return TModel */
    public function create(array $attributes): Model;

    /**
     * @param  TModel  $model
     * @return TModel
     */
    public function update(Model $model, array $attributes): Model;

    /** @param  TModel  $model */
    public function delete(Model $model): void;
}
