<?php

namespace Tests\Unit;

use App\Services\Keyboard\KeyboardShortcutService;
use Tests\TestCase;

class KeyboardShortcutCatalogTest extends TestCase
{
    public function test_default_shortcuts_are_unique_and_not_reserved(): void
    {
        $service = new KeyboardShortcutService();
        $service->assertCatalogUnique();

        $ids = array_column($service->catalog(), 'id');
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertContains('sale.pay', $ids);
        $this->assertContains('purchase.save', $ids);
        $this->assertNotSame(
            $service->normalize('F8'),
            $service->normalize('F7')
        );
    }
}
