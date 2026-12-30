<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\UserResource;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Person;

/** Everyone the shop knows, with one person open beside the list. */
class Customers extends Page
{
    use InConsole, WithPagination;

    protected static ?string $slug = 'customers';

    protected static ?string $title = 'Customers';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-user-3-line';

    protected string $view = 'paywarr-console::customers';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'show', except: 'all')]
    public string $segment = 'all';

    #[Url(as: 'person', except: null)]
    public ?int $open = null;

    public const SEGMENTS = ['all' => 'Everyone', 'active' => 'Active', 'late' => 'Payment late', 'suspended' => 'Suspended', 'none' => 'No subscription', 'new' => 'New this month'];

    public static function canAccess(): bool
    {
        return UserResource::canViewAny();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'segment'], true)) {
            $this->resetPage();
        }
    }

    public function show(?int $id): void
    {
        $this->open = $this->open === $id ? null : $id;
    }

    private static function everyone()
    {
        return UserResource::getEloquentQuery()->reorder();
    }

    private function query(string $segment)
    {
        // Lists of ids, not a lookup per customer: SQLite has no index on user_id.
        $having = fn (string $status) => Service::where('status', $status)->select('user_id');

        return match ($segment) {
            'active' => self::everyone()->whereIn('id', $having(Service::STATUS_ACTIVE)),
            'late' => self::everyone()->whereIn('id', Invoice::where('status', Invoice::STATUS_PENDING)->where('due_at', '<', now())->select('user_id')),
            'suspended' => self::everyone()->whereIn('id', $having(Service::STATUS_SUSPENDED)),
            'none' => self::everyone()->whereNotIn('id', Service::whereNotNull('user_id')->select('user_id'))->whereNull('role_id'),
            'new' => self::everyone()->where('created_at', '>=', now()->startOfMonth()),
            default => self::everyone(),
        };
    }

    protected function getViewData(): array
    {
        $words = array_slice(array_filter(explode(' ', trim($this->search))), 0, 5);
        $people = Person::counted($this->query($this->segment))
            ->when($words, function ($query) use ($words) {
                foreach ($words as $word) {
                    $like = '%' . addcslashes($word, '%_\\') . '%';
                    $query->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like));
                }
            })
            ->with(['services' => fn ($q) => $q->where('status', Service::STATUS_ACTIVE)->with(['plan', 'product'])])
            ->latest('id')->simplePaginate(20);
        $counts = Cache::remember('paywarr-console:' . auth()->id() . ':segments', 30, fn () => array_map(fn (string $segment) => $this->query($segment)->count(), array_combine($keys = array_keys(self::SEGMENTS), $keys)));
        $person = $this->open ? self::everyone()->find($this->open) : null;
        // Seeing the list does not always mean seeing the person.
        $person = $person && (UserResource::canView($person) || UserResource::canEdit($person)) ? $person : null;

        return ['people' => $people, 'counts' => $counts, 'mayServices' => \App\Admin\Resources\ServiceResource::canViewAny(),
            'pane' => $person ? Person::of(Person::counted(User::whereKey($person->id))->first()) : null];
    }
}
