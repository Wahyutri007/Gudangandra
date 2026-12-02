<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\MenuCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class FavoriteMenus extends Component
{
    #[Locked]
    public bool $compact = false;

    public string $notice = '';

    public function mount(bool $compact = false): void
    {
        $this->compact = $compact;
    }

    public function toggle(string $id): void
    {
        DB::transaction(function () use ($id) {
            $user = $this->currentUser(lock: true);
            validator(['menu' => $id], ['menu' => ['required', 'string', Rule::in(array_column(MenuCatalog::forUser($user), 'id'))]], [
                'menu.in' => 'Menu ini tidak tersedia untuk akun Anda.',
            ])->validate();

            $ids = array_column(MenuCatalog::favorites($user), 'id');
            $ids = in_array($id, $ids, true)
                ? array_values(array_diff($ids, [$id]))
                : [...$ids, $id];
            $user->forceFill(['favorite_menus' => $ids])->save();
        });
        $this->resetValidation();
        $this->notice = 'Pilihan favorit tersimpan.';
    }

    private function currentUser(bool $lock = false): User
    {
        $user = User::query()->when($lock, fn ($query) => $query->lockForUpdate())->find(auth()->id());
        abort_unless($user?->active && ($user->isAdmin() || $user->isCashier()), 403);

        return $user;
    }

    public function render()
    {
        $user = $this->currentUser();
        $favoriteMenus = MenuCatalog::favorites($user);

        return view('livewire.favorite-menus', [
            'favoriteMenus' => $favoriteMenus,
            'selectedIds' => array_column($favoriteMenus, 'id'),
            'menuGroups' => $this->compact ? collect() : collect(MenuCatalog::forUser($user))->groupBy('group'),
        ]);
    }
}
