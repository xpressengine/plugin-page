<?php

namespace Xpressengine\Plugins\Page\Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Xpressengine\Menu\MenuHandler;
use Xpressengine\Plugins\Comment\Models\Comment;
use Xpressengine\Plugins\Page\Models\PageComment;
use Xpressengine\Plugins\Page\Module\Page;
use Xpressengine\User\Models\User;

class PageCommentTest extends TestCase
{
    use DatabaseTransactions;

    public function testAdminListLinksOnlyCommentsWithValidPageMappings()
    {
        $user = User::where('login_id', 'admin')->firstOrFail();
        $this->actingAs($user);
        $menus = app(MenuHandler::class);
        $menu = $menus->createMenu(['title' => 'Comment pages']);
        $handler = app('xe.page.handler');
        $comments = app('xe.comment');
        $links = [];
        $targets = [];
        foreach (['original', 'missing'] as $key) {
            $slug = 'comments-' . bin2hex(random_bytes(6));
            $item = $menus->createItem($menu, [
                'title' => $slug, 'url' => $slug, 'type' => Page::getId(), 'ordering' => 1,
                'target' => '', 'description' => '', 'parent_id' => null,
            ], ['comment' => 'true', 'mobile' => 'false']);
            $target = $handler->getPageCommentTarget($item->getKey());
            $targets[$key] = $target;
            $comment = $comments->create([
                'instance_id' => $comments->getInstanceId($item->getKey()),
                'target_type' => PageComment::class, 'target_id' => $target->getUid(),
                'target_author_id' => $user->id, 'content' => 'Comment ' . $key,
                'display' => Comment::DISPLAY_VISIBLE, 'format' => Comment::FORMAT_NONE,
            ], $user);
            $links[$key] = $slug . '#comment-' . $comment->id;
        }
        $list = route('comment::manage.index', [], false);
        $this->get($list)->assertOk()->assertSee($links['original'], false)->assertSee($links['missing'], false);
        $target = $targets['missing'];
        $module = $menus->getModuleHandler()->getModuleObject(Page::getId());
        self::assertNull($module->getTypeItem((int) $target->getUid()));
        $page = $target->getPageModel();
        self::assertSame($page->id, $module->getTypeItem($page->id)->id);
        self::assertSame($page->id, $target->getPageModel(PageComment::MODE_MOBILE)->id);
        $unchanged = $target->data;
        $target->data = json_encode(['pc' => ['ko' => $targets['original']->getPageModel()->id]]);
        $target->save();
        $this->get($list)->assertOk()->assertSee($links['original'], false)->assertDontSee($links['missing'], false);
        $target->data = json_encode(['pc' => ['ko' => 'missing-document']]);
        $target->save();
        self::assertInstanceOf(\Xpressengine\User\Models\UnknownUser::class, $target->getAuthor());
        self::assertSame('', $target->getLink($item->route));
        $this->get($list)->assertOk()->assertSee($links['original'], false)->assertDontSee($links['missing'], false);
        $target->data = $unchanged;
        $target->save();
        self::assertSame($page->id, $target->getPageModel()->id);
        app('xe.config')->remove($handler->getPageConfig($target->getInstanceId()));
        self::assertNull($target->getPageModel(PageComment::MODE_MOBILE));
        $this->get($list)->assertOk()->assertSee($links['original'], false)->assertDontSee($links['missing'], false);
        $target->delete();
        self::assertNull($handler->getPageModel($target->getInstanceId()));
        $this->get($list)->assertOk()->assertSee($links['original'], false)->assertDontSee($links['missing'], false);
    }
}
