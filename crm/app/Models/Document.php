<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @property string $id
 * @property string $user_id
 * @property string $file_path
 * @property string $original_filename
 * @property int|null $file_size
 * @property string $document_type
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Document extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The attributes that are guarded against mass assignment.
     *
     * @var array<int, string>
     */
    protected $guarded = ['id'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    /**
     * Resolve the document size in bytes without extra remote storage calls when persisted.
     */
    public function resolveFileSize(): int
    {
        if ($this->file_size !== null) {
            return $this->file_size;
        }

        if (empty($this->file_path)) {
            return 0;
        }

        try {
            return Storage::exists($this->file_path) ? (int) Storage::size($this->file_path) : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    protected static function booted(): void
    {
        $invalidate = function (Document $doc): void {
            Cache::forget("user:{$doc->user_id}:documents");
            Cache::forget('admin:analytics:summary');
        };

        static::saved($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
    }

    /**
     * Get the user that owns the document.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the tax history records generated from this document.
     */
    public function taxHistories(): HasMany
    {
        return $this->hasMany(TaxHistory::class);
    }

    /**
     * Get the OCR recognition result for the document.
     */
    public function recognizedDocument(): HasOne
    {
        return $this->hasOne(RecognizedDocument::class);
    }
}
