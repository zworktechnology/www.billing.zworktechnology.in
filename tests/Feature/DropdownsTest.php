<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

class DropdownsTest extends TestCase
{
    /** select.js finds dropdowns by this class. It also makes an inline onchange run when the page opens. */
    public function test_every_dropdown_is_searchable(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views', \FilesystemIterator::SKIP_DOTS));
        $found = 0;

        foreach ($views as $view) {
            preg_match_all('/<select\s[^\n]*/', file_get_contents($view->getPathname()), $selects);
            foreach ($selects[0] as $select) {
                if (! str_contains($select, 'name=')) {
                    continue; // mentioned in a comment
                }
                $found++;
                $this->assertStringContainsString('class="form-select', $select, $view->getPathname());
                $this->assertStringNotContainsString('onchange=', $select, $view->getPathname());
            }
        }

        $this->assertGreaterThan(15, $found);
    }
}
