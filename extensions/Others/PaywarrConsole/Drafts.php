<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Models\Property;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * What somebody is in the middle of making, kept until they finish it: on their own account, beside their
 * preferences. Files are not kept, and neither is what is typed into a password field.
 */
trait Drafts
{
    #[Locked]
    public ?string $draft = null;

    /** Drafts of this kind, newest first. @return list<array{id: string, name: string, at: int}> */
    public static function drafts(?string $of = null): array
    {
        $of ??= static::getResource()::getSlug();
        $drafts = [];
        foreach (self::kept()->where('key', 'like', 'draft:%')->get() as $row) {
            $kept = json_decode((string) $row->value, true);
            if (is_array($kept) && ($kept['of'] ?? null) === $of) {
                $drafts[] = ['id' => substr($row->key, 6), 'name' => (string) ($kept['name'] ?? ''), 'at' => (int) ($kept['at'] ?? 0)];
            }
        }
        usort($drafts, fn (array $a, array $b) => $b['at'] <=> $a['at']);

        return $drafts;
    }

    public function keepDraft(): void
    {
        abort_unless($this->mayKeep(), 403);
        if ($this->draft === null && count(static::drafts($this->draftOf())) >= 10) {
            Notification::make()->warning()->title(__('You have ten drafts already. Finish or delete one first.'))->send();

            return;
        }
        $json = json_encode(['of' => $this->draftOf(), 'name' => mb_substr(trim((string) ($this->data['name'] ?? '')), 0, 120), 'at' => time(), 'data' => self::plain($this->withoutSecrets($this->data ?? []))], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 60000) {
            Notification::make()->danger()->title(__('This is too much to keep as a draft. Finish it, or make the description shorter.'))->send();

            return;
        }
        $this->draft ??= (string) Str::uuid();
        Property::withoutEvents(fn () => Property::updateOrCreate(['model_type' => Prefs::TYPE, 'model_id' => Auth::id(), 'key' => "draft:$this->draft"], ['name' => 'Paywarr Console', 'value' => $json]));
        $this->dispatch('c-kept');
        Notification::make()->success()->title(__('Draft saved'))->body(__($this->draftWhere()))->send();
    }

    public function dropDraft(string $id): void
    {
        self::kept()->where('key', "draft:$id")->delete();
        if ($this->draft === $id) {
            $this->draft = null;
        }
    }

    /** The answers of a draft, as far as this page still asks for them. */
    protected function takeUpDraft(string $id): void
    {
        $kept = json_decode((string) self::kept()->where('key', "draft:$id")->value('value'), true);
        if (is_array($kept) && ($kept['of'] ?? null) === $this->draftOf() && is_array($kept['data'] ?? null)) {
            $this->draft = $id;
            $this->data = array_replace($this->data ?? [], $kept['data']);
        }
    }

    /** What the draft is of: a page only takes up its own. */
    protected function draftOf(): string
    {
        return static::getResource()::getSlug();
    }

    protected function mayKeep(): bool
    {
        return static::getResource()::canCreate();
    }

    protected function draftWhere(): string
    {
        return 'Only you can see it. You find it here and in the catalog.';
    }

    /** A page with password fields says which answers they are in. */
    protected function withoutSecrets(array $data): array
    {
        return $data;
    }

    private static function kept()
    {
        return Property::where('model_type', Prefs::TYPE)->where('model_id', Auth::id());
    }

    /** Only what can be written down: an uploaded file is not. */
    private static function plain(array $data): array
    {
        return array_map(fn ($value) => is_array($value) ? self::plain($value) : $value, array_filter($data, fn ($value) => $value === null || is_scalar($value) || is_array($value)));
    }
}
