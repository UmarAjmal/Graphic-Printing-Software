<?php

namespace App\Services\Keyboard;

use App\Models\KeyboardShortcut;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class KeyboardShortcutService
{
    public const CACHE_KEY = 'keyboard_shortcuts.bindings';

    public function catalog(): array
    {
        return array_values(config('keyboard.actions', []));
    }

    public function reserved(): array
    {
        return array_map([$this, 'normalize'], config('keyboard.reserved', []));
    }

    public function bindings(): array
    {
        return Cache::remember(self::CACHE_KEY, 120, function () {
            $overrides = [];

            try {
                if (Schema::hasTable('keyboard_shortcuts')) {
                    $overrides = KeyboardShortcut::query()
                        ->pluck('chord', 'action')
                        ->all();
                }
            } catch (\Throwable) {
                $overrides = [];
            }

            $map = [];
            foreach ($this->catalog() as $action) {
                $id = $action['id'];
                $chord = $this->normalize($overrides[$id] ?? $action['default']);
                $map[$id] = $chord;
            }

            return $map;
        });
    }

    public function shared(): array
    {
        $bindings = $this->bindings();
        $byChord = [];
        $actions = [];

        foreach ($this->catalog() as $action) {
            $chord = $bindings[$action['id']] ?? $this->normalize($action['default']);
            $row = [
                ...$action,
                'chord' => $chord,
                'is_custom' => $this->normalize($action['default']) !== $chord,
            ];
            $actions[] = $row;
            $byChord[$chord] = $action['id'];
        }

        return [
            'actions' => $actions,
            'by_chord' => $byChord,
            'reserved' => $this->reserved(),
        ];
    }

    public function save(array $updates): array
    {
        $catalog = collect($this->catalog())->keyBy('id');
        $next = $this->bindings();

        foreach ($updates as $action => $chord) {
            if (!$catalog->has($action)) {
                throw ValidationException::withMessages([
                    'shortcuts' => "Unknown action: {$action}",
                ]);
            }
            $next[$action] = $this->normalize($chord);
        }

        $this->assertUnique($next);
        $this->assertNotReserved($next);

        foreach ($next as $action => $chord) {
            $default = $this->normalize($catalog[$action]['default']);
            if ($chord === $default) {
                KeyboardShortcut::query()->where('action', $action)->delete();
                continue;
            }

            KeyboardShortcut::query()->updateOrCreate(
                ['action' => $action],
                ['chord' => $chord]
            );
        }

        Cache::forget(self::CACHE_KEY);

        return $this->shared();
    }

    public function reset(): array
    {
        KeyboardShortcut::query()->delete();
        Cache::forget(self::CACHE_KEY);

        return $this->shared();
    }

    public function assertCatalogUnique(): void
    {
        $defaults = [];
        foreach ($this->catalog() as $action) {
            $defaults[$action['id']] = $this->normalize($action['default']);
        }
        $this->assertUnique($defaults);
        $this->assertNotReserved($defaults);
    }

    public function normalize(string $chord): string
    {
        $parts = preg_split('/\s*\+\s*/', trim($chord)) ?: [];
        $mods = ['Ctrl' => false, 'Alt' => false, 'Shift' => false, 'Meta' => false];
        $key = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $raw = $part;
            $lower = strtolower($raw);
            if (in_array($lower, ['ctrl', 'control', 'cmd', 'meta', 'alt', 'option', 'shift'], true)) {
                if (in_array($lower, ['ctrl', 'control'], true)) {
                    $mods['Ctrl'] = true;
                } elseif (in_array($lower, ['cmd', 'meta'], true)) {
                    $mods['Meta'] = true;
                } elseif (in_array($lower, ['alt', 'option'], true)) {
                    $mods['Alt'] = true;
                } else {
                    $mods['Shift'] = true;
                }
                continue;
            }
            $key = $this->normalizeKey($raw);
        }

        $prefix = [];
        foreach (['Ctrl', 'Alt', 'Shift', 'Meta'] as $mod) {
            if ($mods[$mod]) {
                $prefix[] = $mod;
            }
        }

        if ($key === '') {
            return implode('+', $prefix) ?: '';
        }

        return implode('+', [...$prefix, $key]);
    }

    private function normalizeKey(string $key): string
    {
        $map = [
            'esc' => 'Escape',
            'escape' => 'Escape',
            'return' => 'Enter',
            'ins' => 'Insert',
            'del' => 'Delete',
            'down' => 'ArrowDown',
            'up' => 'ArrowUp',
            'left' => 'ArrowLeft',
            'right' => 'ArrowRight',
            'spacebar' => 'Space',
            ' ' => 'Space',
            'slash' => '/',
            'question' => '?',
        ];

        $lower = strtolower($key);
        if (isset($map[$lower])) {
            return $map[$lower];
        }

        if (preg_match('/^f([1-9]|1[0-2])$/i', $key)) {
            return strtoupper($key);
        }

        if (strlen($key) === 1) {
            return strtoupper($key);
        }

        return $key;
    }

    private function assertUnique(array $bindings): void
    {
        $seen = [];
        foreach ($bindings as $action => $chord) {
            if ($chord === '') {
                throw ValidationException::withMessages([
                    'shortcuts' => "Empty shortcut for {$action}.",
                ]);
            }
            if (isset($seen[$chord])) {
                throw ValidationException::withMessages([
                    'shortcuts' => "{$chord} is already used by {$seen[$chord]}. The same key cannot be assigned twice.",
                ]);
            }
            $seen[$chord] = $action;
        }
    }

    private function assertNotReserved(array $bindings): void
    {
        $reserved = array_flip($this->reserved());
        foreach ($bindings as $action => $chord) {
            if (isset($reserved[$chord])) {
                throw ValidationException::withMessages([
                    'shortcuts' => "{$chord} is reserved by the browser or operating system ({$action}).",
                ]);
            }
        }
    }
}
