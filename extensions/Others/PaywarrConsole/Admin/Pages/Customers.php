<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\UserResource;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Filament\Pages\Page;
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

    private function query(string $segment)
    {
        $late = fn ($q) => $q->where('status', Invoice::STATUS_PENDING)->where('due_at', '<', now());

        return match ($segment) {
            'active' => User::whereHas('services', fn ($q) => $q->where('status', Service::STATUS_ACTIVE)),
            'late' => User::whereHas('invoices', $late),
            'suspended' => User::whereHas('services', fn ($q) => $q->where('status', Service::STATUS_SUSPENDED)),
            'none' => User::whereDoesntHave('services')->whereNull('role_id'),
            'new' => User::where('created_at', '>=', now()->startOfMonth()),
            default => User::query(),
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
            ->latest('id')->paginate(20);
        $counts = [];
        foreach (array_keys(self::SEGMENTS) as $segment) {
            $counts[$segment] = $this->query($segment)->count();
        }
        $person = $this->open ? User::find($this->open) : null;

        return ['people' => $people, 'counts' => $counts, 'mayServices' => \App\Admin\Resources\ServiceResource::canViewAny(),
            'pane' => $person ? Person::of(Person::counted(User::whereKey($person->id))->first()) : null];
    }
}
