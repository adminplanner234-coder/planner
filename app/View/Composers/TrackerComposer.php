<?php

namespace App\View\Composers;

use App\Models\User;
use App\Services\Tracker;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gives the page layouts what they share with the browser (window.APP) and the side menu.
 */
class TrackerComposer
{
    public function __construct(private Tracker $tracker, private Request $request) {}

    public function compose(View $view): void
    {
        $user = $this->request->user();
        $view->with('app', $this->browserData($user, $view->getData()['coverYear'] ?? null));

        if ($user) {
            $view->with([
                'user' => $user,
                'navItems' => $this->navItems($user),
                'page' => $this->request->route()?->getName(),
                'demoToday' => config('tracker.demo_today') ? $this->tracker->today() : null,
                'demoMode' => (bool) config('tracker.demo_mode'),
            ]);
        }
    }

    /**
     * window.APP: the settings the JavaScript in public/assets/js reads.
     *
     * @return array{base: string, loginUrl: string, page: ?string, user: ?array<string, mixed>, prefs: mixed, nav: array<string, list<array{route: string, label: string, icon: string}>>, config: array<string, mixed>}
     */
    private function browserData(?User $user, ?int $coverYear): array
    {
        return [
            'base' => rtrim(url('/'), '/'),
            'loginUrl' => route('login'),
            'page' => $this->request->route()?->getName(),
            'user' => $user?->toTracker(),
            'prefs' => $user ? ($user->prefs ?: new \stdClass) : null,
            'nav' => [
                'employee' => $this->navFor('employee'),
                'admin' => $this->navFor('admin'),
            ],
            'config' => [
                'office' => config('tracker.office'),
                'planYear' => ($user ? $this->tracker->year($user) : $coverYear) ?? $this->tracker->thisYear(),
                'demoToday' => config('tracker.demo_today') ?: null,
                'reportDueDay' => (int) config('tracker.report_due_day'),
                'maxFileMb' => (int) config('tracker.max_file_mb'),
                'maxFileDescription' => (int) config('tracker.max_file_description'),
                'assignedAreas' => config('tracker.assigned_areas'),
                'budgetSources' => config('tracker.budget_sources'),
                'expenseTypes' => collect(config('tracker.expense_types'))
                    ->map(fn (string $name, int|string $uacs) => ['uacs' => (string) $uacs, 'name' => $name])
                    ->values()->all(),
            ],
        ];
    }

    /**
     * @return list<array{route: string, label: string, icon: string}>
     */
    private function navFor(string $role): array
    {
        $items = [];
        foreach (config('tracker.nav.'.$role, []) as $route => [$label, $icon]) {
            $items[] = ['route' => $route, 'label' => $label, 'icon' => $icon];
        }

        return $items;
    }

    /**
     * @return list<array{route: string, label: string, icon: string, url: string}>
     */
    private function navItems(User $user): array
    {
        return array_map(
            fn (array $item) => [...$item, 'url' => route($item['route'])],
            $this->navFor($user->role),
        );
    }
}
