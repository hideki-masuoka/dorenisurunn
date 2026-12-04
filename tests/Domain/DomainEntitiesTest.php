<?php

declare(strict_types=1);

namespace Tests\Domain;

use App\Domain\Comment;
use App\Domain\Theme;
use App\Domain\TokenHasher;
use App\Domain\Topic;
use App\Domain\TopicImage;
use App\Domain\TopicStatus;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DomainEntitiesTest extends TestCase
{
    public function testThemeSerializesToArray(): void
    {
        $theme = new Theme(
            id: 'abc123def456',
            title: 'PHPカンファレンス座談会',
            description: 'みんなで話したいテーマを持ち寄ろう',
            createdAt: '2026-12-04T03:00:00Z',
        );

        self::assertSame([
            'id' => 'abc123def456',
            'title' => 'PHPカンファレンス座談会',
            'description' => 'みんなで話したいテーマを持ち寄ろう',
            'createdAt' => '2026-12-04T03:00:00Z',
        ], $theme->toArray());
    }

    public function testTopicDoesNotExposeAuthorTokenHashAndComputesIsOwner(): void
    {
        $ownerToken = 'secret-browser-token';
        $topic = new Topic(
            id: 'topic-1',
            themeId: 'theme-1',
            title: 'PHP 8.6 の新機能どう思う？',
            description: '気になる機能について話したい',
            authorName: 'たろう',
            authorTokenHash: TokenHasher::hash($ownerToken),
            status: TopicStatus::Pending,
            likesCount: 3,
            commentsCount: 1,
            createdAt: '2026-12-04T03:10:00Z',
        );

        $ownerView = $topic->toPublicArray($ownerToken);
        self::assertArrayNotHasKey('authorTokenHash', $ownerView);
        self::assertTrue($ownerView['isOwner']);
        self::assertSame('pending', $ownerView['status']);
        self::assertSame(3, $ownerView['likesCount']);

        $otherView = $topic->toPublicArray('another-token');
        self::assertFalse($otherView['isOwner']);

        $anonView = $topic->toPublicArray(null);
        self::assertFalse($anonView['isOwner']);
    }

    public function testCommentComputesIsOwnerWithoutExposingHash(): void
    {
        $ownerToken = 'my-token';
        $comment = new Comment(
            id: 'comment-1',
            themeId: 'theme-1',
            topicId: 'topic-1',
            body: 'とても気になります！',
            authorName: '',
            authorTokenHash: TokenHasher::hash($ownerToken),
            createdAt: '2026-12-04T03:20:00Z',
        );

        $ownerView = $comment->toPublicArray($ownerToken);
        self::assertArrayNotHasKey('authorTokenHash', $ownerView);
        self::assertTrue($ownerView['isOwner']);
        self::assertSame('とても気になります！', $ownerView['body']);

        $otherView = $comment->toPublicArray('wrong-token');
        self::assertFalse($otherView['isOwner']);
    }

    public function testTopicStatusRejectsInvalidValue(): void
    {
        $this->expectException(\ValueError::class);
        TopicStatus::from('invalid');
    }

    public function testTopicExposesImageUrlInsteadOfRawDataUrl(): void
    {
        $dataUrl = 'data:image/png;base64,' . base64_encode('fake-png-bytes');
        $topic = new Topic(
            id: 'topic-img',
            themeId: 'theme-1',
            title: '画像付き話題',
            description: '',
            authorName: '',
            authorTokenHash: 'hash',
            status: TopicStatus::Pending,
            likesCount: 0,
            commentsCount: 0,
            createdAt: '2026-12-04T03:10:00Z',
            imageDataUrl: $dataUrl,
        );

        $public = $topic->toPublicArray();
        self::assertArrayNotHasKey('imageDataUrl', $public);
        self::assertSame('/api/themes/theme-1/topics/topic-img/image?v=' . substr(sha1($dataUrl), 0, 8), $public['imageUrl']);
    }

    public function testTopicImageValidatesAndDecodesAllowedMimeTypes(): void
    {
        $raw = 'hello-image';
        $decoded = TopicImage::parseDataUrl('data:image/webp;base64,' . base64_encode($raw));
        self::assertSame('image/webp', $decoded['mimeType']);
        self::assertSame($raw, $decoded['binary']);

        $this->expectException(InvalidArgumentException::class);
        TopicImage::parseDataUrl('data:image/svg+xml;base64,' . base64_encode('<svg></svg>'));
    }
}
