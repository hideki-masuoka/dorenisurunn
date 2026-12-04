<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use App\Domain\Comment;
use App\Domain\Theme;
use App\Domain\Topic;
use App\Domain\TopicStatus;
use App\Infrastructure\JsonFileBoardRepository;
use PHPUnit\Framework\TestCase;

final class JsonFileBoardRepositoryTest extends TestCase
{
    private string $tempFile;
    private JsonFileBoardRepository $repository;

    protected function setUp(): void
    {
        $this->tempFile = sys_get_temp_dir() . '/dorenisurunn-test-' . bin2hex(random_bytes(4)) . '.json';
        $this->repository = new JsonFileBoardRepository($this->tempFile);
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempFile)) {
            unlink($this->tempFile);
        }
    }

    public function testCreatesAndFindsTheme(): void
    {
        self::assertNull($this->repository->findTheme('missing'));

        $theme = new Theme('t1', 'テーマ1', '説明文', '2026-12-04T00:00:00Z');
        $this->repository->createTheme($theme);

        $found = $this->repository->findTheme('t1');
        self::assertNotNull($found);
        self::assertSame('テーマ1', $found->title);
        self::assertSame('説明文', $found->description);
    }

    public function testTopicLifecycleAndLikesAndStatus(): void
    {
        $this->repository->createTheme(new Theme('t1', 'テーマ1', '', '2026-12-04T00:00:00Z'));

        $topic = new Topic(
            id: 'top1',
            themeId: 't1',
            title: '話題A',
            description: '詳細A',
            authorName: '匿名',
            authorTokenHash: 'hash1',
            status: TopicStatus::Pending,
            likesCount: 0,
            commentsCount: 0,
            createdAt: '2026-12-04T00:01:00Z',
            imageDataUrl: 'data:image/png;base64,' . base64_encode('img'),
        );
        $this->repository->createTopic($topic);

        $topics = $this->repository->listTopicsByTheme('t1');
        self::assertCount(1, $topics);
        self::assertSame('話題A', $topics[0]->title);
        self::assertSame('data:image/png;base64,' . base64_encode('img'), $topics[0]->imageDataUrl);

        $liked1 = $this->repository->incrementTopicLikes('t1', 'top1');
        $liked2 = $this->repository->incrementTopicLikes('t1', 'top1');
        self::assertNotNull($liked1);
        self::assertNotNull($liked2);
        self::assertSame(1, $liked1->likesCount);
        self::assertSame(2, $liked2->likesCount);

        $updated = $this->repository->updateTopicStatus('t1', 'top1', TopicStatus::Discussing);
        self::assertNotNull($updated);
        self::assertSame(TopicStatus::Discussing, $updated->status);

        self::assertNull($this->repository->incrementTopicLikes('t1', 'missing'));
        self::assertNull($this->repository->updateTopicStatus('t1', 'missing', TopicStatus::Done));

        $edited = $this->repository->updateTopicContent('t1', 'top1', '話題A改', '更新後詳細', null);
        self::assertNotNull($edited);
        self::assertSame('話題A改', $edited->title);
        self::assertSame('更新後詳細', $edited->description);
        self::assertNull($edited->imageDataUrl);
        self::assertNull($this->repository->updateTopicContent('t1', 'missing', 'x', '', null));
    }

    public function testCommentLifecycleUpdatesCommentsCountAndDeletesCascade(): void
    {
        $this->repository->createTheme(new Theme('t1', 'テーマ1', '', '2026-12-04T00:00:00Z'));
        $this->repository->createTopic(new Topic(
            id: 'top1',
            themeId: 't1',
            title: '話題A',
            description: '',
            authorName: '',
            authorTokenHash: 'hash1',
            status: TopicStatus::Pending,
            likesCount: 0,
            commentsCount: 0,
            createdAt: '2026-12-04T00:01:00Z',
        ));

        $comment = new Comment(
            id: 'c1',
            themeId: 't1',
            topicId: 'top1',
            body: 'コメント1',
            authorName: '参加者',
            authorTokenHash: 'hash2',
            createdAt: '2026-12-04T00:02:00Z',
        );
        $this->repository->createComment($comment);

        $topicAfterAdd = $this->repository->findTopic('t1', 'top1');
        self::assertNotNull($topicAfterAdd);
        self::assertSame(1, $topicAfterAdd->commentsCount);
        self::assertCount(1, $this->repository->listCommentsByTopic('t1', 'top1'));

        self::assertTrue($this->repository->deleteComment('t1', 'top1', 'c1'));
        self::assertFalse($this->repository->deleteComment('t1', 'top1', 'c1'));

        $topicAfterDelete = $this->repository->findTopic('t1', 'top1');
        self::assertNotNull($topicAfterDelete);
        self::assertSame(0, $topicAfterDelete->commentsCount);

        $this->repository->createComment($comment);
        self::assertTrue($this->repository->deleteTopic('t1', 'top1'));
        self::assertNull($this->repository->findTopic('t1', 'top1'));
        self::assertCount(0, $this->repository->listCommentsByTopic('t1', 'top1'));
    }
}
