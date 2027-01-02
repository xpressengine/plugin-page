<?php

namespace Xpressengine\Plugins\Page\Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Xpressengine\Menu\MenuHandler;
use Xpressengine\Plugins\Page\Module\Page;
use Xpressengine\User\Models\User;

class PageAttachmentTest extends TestCase
{
    use DatabaseTransactions;

    public function testPageUpdateDoesNotDetachOtherSources()
    {
        $user = User::where('login_id', 'admin')->firstOrFail();
        $this->actingAs($user);
        Storage::fake('private');
        $menus = app(MenuHandler::class);
        $menu = $menus->createMenu(['title' => 'Attachment test']);
        $item = $menus->createItem($menu, [
            'title' => 'Article', 'url' => 'page-'.bin2hex(random_bytes(6)), 'type' => Page::getId(),
            'ordering' => 1, 'target' => '', 'description' => '', 'parent_id' => null,
        ], ['comment' => 'true', 'mobile' => 'false']);
        $id = $item->getKey();
        $document = app('xe.page.handler')->getPageModel($id);
        $storage = app('xe.storage');
        $body = $storage->create('body', 'media_library', 'body.txt', 'private', null, $user);
        $other = $storage->create('other', 'editor', 'other.txt', 'private', null, $user);
        $outside = $storage->create('outside', 'editor', 'outside.txt', 'private', null, $user);
        $storage->bind($document->id, $outside);
        $storage->syncEditor($document->id, 'summary', [$other->id]);
        $url = route('manage.plugin.page.update', $id, false);
        $args = ['id' => $document->id, 'mode' => 'pc', 'locale' => 'ko', 'pageTitle' => 'Page', 'content' => 'Body'];
        $this->post($url, $args + ['_files' => [$body->id]])->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame([$body->id], array_column(app('xe.editor')->getFiles($document->id, $id), 'id'));
        $this->post($url, $args + ['_files' => []])->assertRedirect()->assertSessionHasNoErrors();
        self::assertFalse($storage->isAttached($document->id, $body));
        foreach ([$other, $outside] as $file) {
            self::assertTrue($storage->isAttached($document->id, $file));
            self::assertSame(1, (int) $file->fresh()->use_count);
        }
    }
}
