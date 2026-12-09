<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesScannerView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AddendumReading extends Model
{
    use HasUuidRouteKey;
    use UsesScannerView;

    protected $fillable = [
        'user_id',
        'project_id',
        'lead_id',
        'kind',
        'title',
        'source_kind',
        'source_url',
        'document_path',
        'document_name',
        'keywords',
        'findings',
        'counts',
        'missing',
        'page_count',
        'saved_search',
    ];

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'findings' => 'array',
            'counts' => 'array',
            'missing' => 'array',
            'saved_search' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function storeDocument(UploadedFile $file): void
    {
        $this->deleteStoredDocument();

        $path = $file->store('addendum-readings', 'local');

        if ($path === false) {
            return;
        }

        $this->document_path = $path;
        $this->document_name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $this->source_kind = 'file';
        $this->source_url = null;
    }

    public function previewDirectory(): string
    {
        return 'addendum-readings/previews/'.$this->uuid;
    }

    public function deletePreviews(): void
    {
        if (filled($this->uuid)) {
            Storage::disk('local')->deleteDirectory($this->previewDirectory());
        }
    }

    public function deleteStoredDocument(): void
    {
        if (filled($this->document_path)) {
            Storage::disk('local')->delete($this->document_path);
        }

        $this->deletePreviews();
        $this->document_path = null;
        $this->document_name = null;
    }

    public function documentResponse(): StreamedResponse|BinaryFileResponse
    {
        abort_unless(
            filled($this->document_path) && Storage::disk('local')->exists($this->document_path),
            404,
        );

        $name = $this->document_name ?: basename((string) $this->document_path);
        $mime = Storage::disk('local')->mimeType($this->document_path) ?: 'application/octet-stream';

        return Storage::disk('local')->response($this->document_path, $name, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$name.'"',
        ]);
    }

    protected static function booted(): void
    {
        static::deleting(function (AddendumReading $reading): void {
            $reading->deleteStoredDocument();
        });
    }
}
