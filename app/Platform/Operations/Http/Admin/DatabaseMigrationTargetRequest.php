<?php

namespace App\Platform\Operations\Http\Admin;

use App\Rules\PublicHost;
use Illuminate\Foundation\Http\FormRequest;

class DatabaseMigrationTargetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'host' => ['nullable', 'string', 'max:253', 'regex:/\A[a-z0-9][a-z0-9.-]*\z/i', new PublicHost('database_migration')],
            'port' => ['required_with:host', 'integer', 'between:1,65535'],
            'database' => ['required_with:host', 'string', 'max:63', 'regex:/\A[a-z0-9_.-]+\z/i'],
            'username' => ['required_with:host', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1024'],
        ];
    }
}
