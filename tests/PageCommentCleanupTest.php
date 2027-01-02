<?php

namespace Xpressengine\Plugins\Page\Tests;

use Illuminate\Support\Facades\DB;
use Tests\Support\ApplicationUserTestCase;
use Xpressengine\Document\Models\Document;
use Xpressengine\Plugins\Comment\Exceptions\TargetCleanupRejected;
use Xpressengine\Plugins\Comment\Models\Comment;
use Xpressengine\Plugins\Comment\Models\Target;
use Xpressengine\Plugins\Page\Models\PageComment;
use Xpressengine\Plugins\Page\Models\PageModel;
use Xpressengine\Plugins\Page\Module\Page;
use Xpressengine\Plugins\Page\PageEntity;
use Xpressengine\User\Models\User;

final class PageCommentCleanupTest extends ApplicationUserTestCase
{
    public function test_page_menu_drop_rolls_back_on_veto_and_retries_all_known_aliases(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $menus = app('xe.menu');
        $menu = $menus->createMenu(['title' => 'Cleanup fixtures']);
        $item = $menus->createItem($menu, [
            'title' => 'Cleanup Page', 'url' => 'cleanup-' . bin2hex(random_bytes(6)),
            'type' => Page::getId(), 'ordering' => 1, 'target' => '', 'description' => '', 'parent_id' => null,
        ], ['comment' => 'true', 'mobile' => 'false']);
        $page = app('xe.page.handler');
        $id = $item->getKey();
        $current = $page->getPageCommentTarget($id);
        $ids = [
            $this->writeComment($current, PageComment::class, $user)->id,
            $this->writeComment($current, PageEntity::class, $user)->id,
            $this->writeComment($current->getPageModel(), PageModel::class, $user)->id,
        ];
        $veto = true;
        Document::deleting(static function (Document $doc) use (&$veto, $ids) {
            return $veto && $doc->id === $ids[2] ? false : null;
        });
        $level = DB::transactionLevel();
        $module = $menus->getModuleHandler()->getModuleObject(Page::getId());
        try {
            $module->deleteMenu($id);
            self::fail('A late page comment veto must cancel menu cleanup.');
        } catch (TargetCleanupRejected) {
            self::assertSame($level, DB::transactionLevel());
        }
        self::assertNotNull($page->getPageConfig($id));
        self::assertNotNull($page->getPageCommentTarget($id));
        self::assertSame(3, Comment::whereKey($ids)->count());
        self::assertSame(3, Target::whereIn('doc_id', $ids)->count());

        $veto = false;
        $module->deleteMenu($id);
        self::assertNull($page->getPageConfig($id));
        self::assertNull($page->getPageCommentTarget($id));
        self::assertFalse(Comment::whereKey($ids)->exists());
        self::assertFalse(Target::whereIn('doc_id', $ids)->exists());
        $module->deleteMenu($id);
        self::assertFalse(Comment::whereKey($ids)->exists());
    }

    private function writeComment($target, string $type, User $author): Comment
    {
        $handler = app('xe.comment');

        return $handler->create([
            'instance_id' => $handler->getInstanceId($target->getInstanceId()), 'target_type' => $type,
            'target_id' => $target->getUid(), 'target_author_id' => $author->id,
            'content' => 'Discussion', 'display' => Comment::DISPLAY_VISIBLE, 'format' => Comment::FORMAT_NONE,
        ], $author);
    }
}
