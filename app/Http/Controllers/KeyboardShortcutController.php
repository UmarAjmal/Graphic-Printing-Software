<?php

namespace App\Http\Controllers;

use App\Services\Keyboard\KeyboardShortcutService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KeyboardShortcutController extends Controller
{
    public function __construct(protected KeyboardShortcutService $keyboard)
    {
    }

    public function index(): Response
    {
        return Inertia::render('Settings/Keyboard', $this->keyboard->shared());
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'shortcuts' => 'required|array',
            'shortcuts.*.action' => 'required|string|max:80',
            'shortcuts.*.chord' => 'required|string|max:80',
        ]);

        $updates = [];
        foreach ($validated['shortcuts'] as $row) {
            $updates[$row['action']] = $row['chord'];
        }

        $shared = $this->keyboard->save($updates);

        return back()->with('success', 'Keyboard shortcuts saved.')->with('keyboard', $shared);
    }

    public function reset()
    {
        $this->keyboard->reset();

        return back()->with('success', 'Keyboard shortcuts restored to defaults.');
    }
}
