<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'description',
        'files',
        'messages',
        'version',
        'published',
        'public_slug',
        'status',
        'files_planned',
        'files_generated',
        'current_file',
        'error',
        'business_inputs',
        'business_context',
    ];

    protected function casts(): array
    {
        return [
            'files' => 'array',
            'messages' => 'array',
            'files_planned' => 'array',
            'files_generated' => 'array',
            'business_inputs' => 'array',
            'business_context' => 'array',
            'published' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(ProjectAsset::class);
    }

    public function toApiArray(bool $includeFiles = true): array
    {
        $data = [
            '_id' => (string) $this->id,
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description ?? '',
            'version' => $this->version ?? 0,
            'published' => (bool) $this->published,
            'publicSlug' => $this->public_slug,
            'status' => $this->status ?? 'pending',
            'filesPlanned' => $this->files_planned ?? [],
            'filesGenerated' => $this->files_generated ?? [],
            'currentFile' => $this->current_file,
            'error' => $this->error,
            'messages' => $this->messages ?? [],
            'businessInputs' => $this->business_inputs ?? [],
            'businessContext' => $this->business_context ?? [],
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];

        if ($includeFiles) {
            $filesObj = [];
            foreach (($this->files ?? []) as $path => $entry) {
                $filesObj[$path] = is_array($entry) ? ($entry['content'] ?? '') : (string) $entry;
            }
            $data['files'] = $filesObj;
        }

        return $data;
    }

    public function appendMessage(string $role, string $content): void
    {
        $messages = $this->messages ?? [];
        $messages[] = [
            'role' => $role,
            'content' => $content,
            'timestamp' => now()->toISOString(),
        ];
        $this->messages = $messages;
    }
}
