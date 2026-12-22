<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Avatars;
use Database\Seeders\AccessSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AvatarTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_add_change_and_remove_a_picture(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->get('/account/profile')->assertOk()->assertSee('Add picture');

        $this->post('/account/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 900, 500)])
            ->assertSessionHasNoErrors()->assertRedirect(route('account.profile'));

        $first = $user->fresh()->avatar;
        Storage::disk('local')->assertExists("avatars/{$first}");

        // Always a square JPEG, whatever was sent.
        $response = $this->get("/avatars/{$user->uid}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring($response->getContent());
        $this->assertSame([Avatars::SIZE, Avatars::SIZE, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
        $this->get('/account/profile')->assertSee('Change picture')->assertSee("/avatars/{$user->uid}?v=", false);

        $this->post('/account/avatar', ['avatar' => UploadedFile::fake()->image('new.jpg', 300, 300)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing("avatars/{$first}");
        $second = $user->fresh()->avatar;
        $this->assertNotSame($first, $second);

        $this->delete('/account/avatar')->assertSessionHas('success');
        Storage::disk('local')->assertMissing("avatars/{$second}");
        $this->assertNull($user->fresh()->avatar);
        $this->get("/avatars/{$user->uid}")->assertNotFound();
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'avatar.removed']);
    }

    public function test_only_real_pictures_are_accepted(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        $bad = [
            UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'),
            UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('cut.png', "\x89PNG\r\n\x1a\n"),
            UploadedFile::fake()->image('big.jpg', 50, 50)->size(3000),
        ];

        foreach ($bad as $file) {
            $this->post('/account/avatar', ['avatar' => $file])->assertSessionHasErrorsIn('avatar', ['avatar']);
        }
        $this->post('/account/avatar')->assertSessionHasErrorsIn('avatar', ['avatar']);

        $this->assertNull($user->fresh()->avatar);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pictures_are_private(): void
    {
        $this->seed(AccessSeeder::class);
        $owner = $this->makeUser();
        $this->actingAs($owner)->post('/account/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg')]);

        $this->actingAs(User::factory()->create())->get("/avatars/{$owner->uid}")->assertNotFound();
        $this->actingAs(User::factory()->create()->givePermissionTo('access.view'))->get("/avatars/{$owner->uid}")->assertOk();
        $this->get('/admin/access')->assertOk()->assertSee("/avatars/{$owner->uid}?v=", false);

        auth()->logout();
        $this->get("/avatars/{$owner->uid}")->assertRedirect('/login');
    }
}
