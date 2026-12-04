<?php

declare(strict_types=1);

namespace Tests\Application;

use App\Application\BoardService;
use App\Infrastructure\JsonFileBoardRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BoardServiceTest extends TestCase
{
    private string $tempFile;
    private BoardService $service;

    protected function setUp(): void
    {
        $this->tempFile = sys_get_temp_dir() . '/dorenisurunn-svc-' . bin2hex(random_bytes(4)) . '.json';
        $this->service = new BoardService(new JsonFileBoardRepository($this->tempFile));
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempFile)) {
            unlink($this->tempFile);
        }
    }

    public function testCreateThemeValidatesTitle(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->createTheme('   ', '説明');
    }

    public function testTopicCreationLikesStatusAndOwnerOnlyDeletion(): void
    {
        $theme = $this->service->createTheme('懇親会トピック', '自由に話そう');
        $topic = $this->service->createTopic(
            themeId: $theme->id,
            title: 'テスト駆動開発どうしてる？',
            description: '現場の運用を聞きたい',
            authorName: 'さとし',
            authorToken: 'token-owner',
        );

        $board = $this->service->getThemeBoard($theme->id, 'token-owner');
        self::assertNotNull($board);
        self::assertCount(1, $board['topics']);
        self::assertTrue($board['topics'][0]['isOwner']);

        $liked = $this->service->likeTopic($theme->id, $topic->id);
        self::assertNotNull($liked);
        self::assertSame(1, $liked->likesCount);

        $updated = $this->service->changeTopicStatus($theme->id, $topic->id, 'discussing');
        self::assertNotNull($updated);
        self::assertSame('discussing', $updated->status->value);

        self::assertSame('forbidden', $this->service->deleteTopic($theme->id, $topic->id, 'other-token'));
        self::assertSame('deleted', $this->service->deleteTopic($theme->id, $topic->id, 'token-owner'));
        self::assertSame('not_found', $this->service->deleteTopic($theme->id, $topic->id, 'token-owner'));
    }

    public function testCommentCreationAndOwnerOnlyDeletion(): void
    {
        $theme = $this->service->createTheme('テーマ', '');
        $topic = $this->service->createTopic($theme->id, '話題', '', '', 'topic-owner');
        $comment = $this->service->createComment(
            themeId: $theme->id,
            topicId: $topic->id,
            body: 'いいね！',
            authorName: '',
            authorToken: 'comment-owner',
        );

        $detail = $this->service->getTopicDetail($theme->id, $topic->id, 'comment-owner');
        self::assertNotNull($detail);
        self::assertCount(1, $detail['comments']);
        self::assertTrue($detail['comments'][0]['isOwner']);

        self::assertSame('forbidden', $this->service->deleteComment($theme->id, $topic->id, $comment->id, 'wrong'));
        self::assertSame('deleted', $this->service->deleteComment($theme->id, $topic->id, $comment->id, 'comment-owner'));
    }

    public function testCreateTopicWithImageAndRetrieveBinary(): void
    {
        $theme = $this->service->createTheme('画像テスト', '');
        $rawImage = 'fake-jpeg-data';
        $dataUrl = 'data:image/jpeg;base64,' . base64_encode($rawImage);

        $topic = $this->service->createTopic(
            themeId: $theme->id,
            title: '写真付きの話題',
            description: '',
            authorName: '',
            authorToken: 'owner-img',
            imageDataUrl: $dataUrl,
        );

        $image = $this->service->getTopicImage($theme->id, $topic->id);
        self::assertNotNull($image);
        self::assertSame('image/jpeg', $image['mimeType']);
        self::assertSame($rawImage, $image['binary']);
    }

    public function testUpdateTopicRequiresOwnerAndHandlesImageActions(): void
    {
        $theme = $this->service->createTheme('編集テスト', '');
        $img1 = 'data:image/png;base64,' . base64_encode('img-one');
        $topic = $this->service->createTopic($theme->id, '元のタイトル', '元の詳細', '', 'owner-1', $img1);

        // 他人は編集不可
        $forbidden = $this->service->updateTopic($theme->id, $topic->id, '改ざん', '', 'keep', null, 'other');
        self::assertSame('forbidden', $forbidden['status']);

        // keep で画像維持しつつタイトル更新
        $kept = $this->service->updateTopic($theme->id, $topic->id, '新しいタイトル', '新しい詳細', 'keep', null, 'owner-1');
        self::assertSame('updated', $kept['status']);
        self::assertNotNull($kept['topic']);
        self::assertSame('新しいタイトル', $kept['topic']->title);
        self::assertSame($img1, $kept['topic']->imageDataUrl);

        // remove で画像削除
        $removed = $this->service->updateTopic($theme->id, $topic->id, '新しいタイトル', '新しい詳細', 'remove', null, 'owner-1');
        self::assertSame('updated', $removed['status']);
        self::assertNotNull($removed['topic']);
        self::assertNull($removed['topic']->imageDataUrl);
    }
}
