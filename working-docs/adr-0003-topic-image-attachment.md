# ADR-0003: 話題への画像添付（クライアント圧縮 + Firestore保存 + キャッシュ配信）

- **日付**: 2026-12-04
- **ステータス**: 承認済

## 1. 背景と課題 (Context)
- 話題一覧（`ThemePage`）および話題詳細（`TopicDetailPage`）において、話題ごとに画像を1枚登録・表示できるようにしたい。
- 現在のシステムは Google Cloud Run + Cloud Firestore（REST API v1）およびローカル JSON フォールバックで構成されており、追加のストレージインフラ（Cloud Storage バケットや IAM 設定）を増やさずに導入したい。
- また、一覧画面では 8 秒間隔の自動ポーリングを行っているため、ポーリングの JSON レスポンスが画像データで肥大化しないようにする必要がある。

## 2. 決定事項 (Decision)
1. **クライアント側でのリサイズ・圧縮と Data URL 送信**
   - フロントエンド（Canvas API）でアップロード画像を長辺最大 960px にリサイズし、JPEG（または透過の可能性がある場合も軽量圧縮）として最大 350KB 以内に収まるよう圧縮して `POST /api/themes/{themeId}/topics` に送信する。
   - サーバー側は `image/jpeg`, `image/png`, `image/webp`, `image/gif` のみ許可し（`image/svg+xml` は XSS 防止のため拒否）、Data URL の構文およびデコード後サイズ（350KB 以下）を検証する。
2. **既存リポジトリへの同梱保存**
   - `Topic` ドメインモデルに任意フィールド `imageDataUrl: ?string` を追加し、`FirestoreBoardRepository` および `JsonFileBoardRepository` にそのまま保存する。
   - 話題削除時に画像データも同時に削除され、整合性が保たれる。
3. **専用配信エンドポイントによる軽量ポーリングとキャッシュ**
   - `Topic::toPublicArray()` には画像バイナリを含めず、`imageUrl: ?string`（画像がある場合 `/api/themes/{themeId}/topics/{topicId}/image`）のみを返す。
   - `GET /api/themes/{themeId}/topics/{topicId}/image` エンドポイントが `imageDataUrl` をデコードし、適切な `Content-Type` と `Cache-Control: public, max-age=86400`、`X-Content-Type-Options: nosniff` を付与してバイナリ配信する。

## 3. 検討した代替案 (Alternatives Considered)
- **代替案 A: Google Cloud Storage (GCS) に画像を保存する**
  - 不採用理由: 1話題1枚の軽量画像に対して GCS バケット・署名付き URL・ローカル開発用モックの構築はオーバーエンジニアリングになる。将来複数枚や高解像度画像が必要になった場合は、`imageUrl` 抽象を維持したまま差し替え可能。
- **代替案 B: ポーリング JSON 内に Base64 画像を直接埋め込む**
  - 不採用理由: 話題数が増えると 8 秒ごとのポーリング通信量が急増し、モバイル回線や Firestore 読み取り体験が悪化する。

## 4. 影響とトレードオフ (Consequences)
- **メリット（Positive）**:
  - Cloud Run / Firestore / ローカル JSON の構成を一切変えずに画像機能を追加できる。
  - ポーリング通信は軽量のまま維持され、画像はブラウザキャッシュが効く。
- **デメリット・リスク（Negative / Risks）**:
  - 1枚あたりのサーバー上限（350KB）を超える巨大な無圧縮画像は受け付けられないため、クライアント圧縮が前提となる。
- **フォローアップ**:
  - 将来的に 1 話題あたり複数枚の画像や動画添付が必要になった場合は、GCS 連携への移行を検討する。
