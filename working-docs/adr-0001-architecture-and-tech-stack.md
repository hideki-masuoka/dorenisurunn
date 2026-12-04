# ADR-0001: Flight PHP 3 + Vite / Svelte 5 ハイブリッド構成と匿名インタラクション設計

- **日付**: 2026-12-04
- **ステータス**: 承認済

## 1. 背景と課題 (Context)
- `dorenisurunn` は、複数の話題を一覧表示し、参加者がそのうちの1つをピックアップしながら皆で話すための Web ツールである。
- 以下の要件・制約を満たす必要がある。
  1. 1つのテーマに複数の話題を登録・一覧表示し、話題ごとの詳細ページとコメント投稿ができる。
  2. 一覧画面で拍手型の「イイネ」リアクション（連打可能）およびステータス管理（未議論 / 話し中 / 完了）ができる。
  3. テーマごとに QR コードでページをシェアできる（URL 限定公開）。
  4. ログイン不要（匿名・任意ニックネーム）で即座に利用でき、同一ブラウザからの投稿のみ削除可能にする。
  5. 参考リポジトリ（`mottophpkansai`）の設計思想（PHP 8.6 / Flight PHP 3 / Svelte 5 / FrankenPHP / Cloud Run / 厳格な品質基盤）を踏襲する。

## 2. 決定事項 (Decision)
1. **Flight PHP 3 + Vite / Svelte 5 ハイブリッド構成（MPA + JSON API）**
   - バックエンド（Flight PHP 3）は `/`, `/themes/{themeId}`, `/themes/{themeId}/topics/{topicId}` の各ページで OGP メタタグと初期データ（`<script id="initial-data" type="application/json">`）を埋め込んだ HTML シェルを配信する。
   - ユーザー操作（テーマ作成、話題登録、イイネ、ステータス変更、コメント投稿、削除、5〜10秒間隔のポーリング）は `/api/...` の JSON API 経由で処理する。
   - 本番コンテナはマルチステージ `Dockerfile`（Node.js ビルド → `dunglas/frankenphp:1-php8.6-alpine`）とし、ローカル開発は PHP 8.5+ のビルトインサーバーと Vite HMR で行う。
2. **URL 限定公開とフロントエンド QR コード生成**
   - テーマ ID は推測困難なランダム識別子（URL-safe ランダム文字列）を発行し、トップページには全テーマ一覧を出さず「新規テーマ作成」と「ブラウザに保存した最近のアクセス履歴（`localStorage`）」のみを表示する。
   - QR コードはサーバー負荷と通信量を抑えるため、フロントエンド側で SVG として生成する。
3. **匿名トークンハッシュによる投稿者本人の削除制御**
   - クライアントは初回利用時にランダムな `authorToken` を生成して `localStorage` に保存し、話題・コメントの投稿および削除リクエスト時に送信する。
   - サーバー側は `authorToken` の SHA-256 ハッシュ（`authorTokenHash`）のみを永続化し、削除時にハッシュの一致を検証する。`authorTokenHash` は API レスポンスには含めない。
4. **品質保証基盤**
   - バックエンド: PHPUnit + PHPStan (Level 8)
   - フロントエンド: Vitest + `@testing-library/svelte` + `svelte-check` + ESLint + Prettier

## 3. 検討した代替案 (Alternatives Considered)
- **代替案 A: 完全 SPA + クライアントサイドルーティング**
  - 不採用理由: SNS やチャットでテーマ URL を共有した際の OGP メタタグ生成や初期表示速度（初回描画までの余分な API ラウンドトリップ回避）において、サーバー側での初期データ埋め込みに劣る。
- **代替案 B: サーバー側で QR コード画像を生成して配信する**
  - 不採用理由: QR コード生成のための画像処理ライブラリや専用エンドポイントが増え、Cloud Run 上のメモリ・CPU を消費する。フロントエンドでの SVG 生成の方が軽量かつ即時表示できる。
- **代替案 C: SSE / WebSocket によるリアルタイムプッシュ**
  - 不採用理由: Cloud Run のリクエストタイムアウトや同時接続数制約との相性が悪く、サーバーレスコストも増加する。5〜10秒間隔の適度なポーリング＋手動更新・操作時即時反映で十分な体験が得られる。

## 4. 影響とトレードオフ (Consequences)
- **メリット（Positive）**:
  - `mottophpkansai` と同じクリーンなレイヤ分離（Domain / Application / Infrastructure / Http）とツールチェーンを維持できる。
  - 初期表示が高速で、テーマ・話題ごとの OGP シェアにも対応しやすい。
  - 匿名利用の気軽さを保ちつつ、誤投稿の削除ニーズにも対応できる。
- **デメリット・リスク（Negative / Risks）**:
  - 同じブラウザの `localStorage` を削除すると自分の過去の投稿を削除できなくなる（匿名ツールとしての割り切り）。
  - PHP（Composer）と Node.js（npm/Vite）の 2 つのツールチェーンを管理する必要がある。
- **フォローアップ**:
  - 本番デプロイ前に Docker コンテナ（PHP 8.6 + FrankenPHP）上での結合動作確認を行う。
