<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\Feature\Admin\AdminTestCase;

class ConfirmWindowTest extends AdminTestCase
{
    public function test_pages_carry_our_own_confirm_window(): void
    {
        $this->actingAs($this->superAdmin())->get('/home')->assertOk()->assertSee('id="confirm-action"', false);
    }

    public function test_no_browser_pop_ups_and_every_question_names_its_action(): void
    {
        foreach (File::files(public_path('assets/js')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/\b(confirm|alert|prompt)\(/', $file->getContents(), $file->getFilename());
        }

        foreach (File::allFiles(resource_path('views')) as $file) {
            // The window's own file only explains how to use it.
            if ($file->getFilename() !== 'confirm.blade.php') {
                $html = $file->getContents();
                $this->assertSame(substr_count($html, 'data-confirm="'), substr_count($html, 'data-confirm-yes="'), $file->getRelativePathname());
            }
        }
    }
}
