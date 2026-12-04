# ADR-0002: Cloud Firestore（REST API v1）による永続化とローカル開発フォールバック

- **日付**: 2026-12-04
- **ステータス**: 承認済

## 1. 背景と課題 (Context)
- `dorenisurunn` は Google Cloud Run 上での運用を前提とし、テーマ・話題・イイネ数・ステータス・コメントの書き込みデータを永続化する必要がある。
- 一方で、PHP 公式の `google/cloud-firestore` SDK は `ext-grpc` 拡張への依存が重く、Alpine ベースの FrankenPHP コンテナイメージでのビルド時間増大・イメージ肥大化・コールドスタート遅延の原因となりやすい。
- また、ローカル開発時やユニットテスト時に毎回 GCP 本番環境や外部ネットワークへ接続せずに高速に検証できる仕組みが必要である。

## 2. 決定事項 (Decision)
1. **本番データストアに Cloud Firestore を採用し、REST API v1 クライアントを実装する**
   - ドメイン層に `BoardRepositoryInterface` を定義し、アプリケーション層・HTTP 層は具体的なストレージ実装に依存しない設計とする。
   - インフラ層に `FirestoreBoardRepository` を実装し、`HttpClientInterface`（本番は `CurlHttpClient`）を通じて Cloud Firestore REST API v1 を呼び出す。
   - 認証トークンは Cloud Run のメタデータサーバー（`http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token`）から取得・メモリキャッシュする（`FIRESTORE_EMULATOR_HOST` 設定時は認証ヘッダを省略してエミュレータへ接続する）。
   - 拍手型イイネのカウントアップには Firestore の `commit`（`fieldTransforms` の `increment`）を使用し、同時アクセス時のロストアップデートを防ぐ。
2. **ローカル開発・テスト用のファイルベースリポジトリを併設する**
   - `JsonFileBoardRepository`（`flock` による排他制御付き JSON ファイル永続化）を実装し、環境変数 `FIRESTORE_PROJECT_ID` が未設定の場合のデフォルト（`data/board.json`）として使用する。
   - `AppFactory` で環境変数（`FIRESTORE_PROJECT_ID`, `FIRESTORE_EMULATOR_HOST`, `DATA_DIR`）に応じてリポジトリ実装を切り替える。

## 3. 検討した代替案 (Alternatives Considered)
- **代替案 A: `google/cloud-firestore` + `ext-grpc` を使用する**
  - 不採用理由: `ext-grpc` のコンパイル・導入により Dockerfile が複雑化・肥大化し、Cloud Run のコールドスタート性能を損なう。必要な操作（テーマ・話題・コメントの CRUD とインクリメント）は REST API v1 で簡潔にカバーできる。
- **代替案 B: SQLite（PDO）を本番でも使用する**
  - 不採用理由: Cloud Run の複数インスタンススケールアウト時にローカルファイルが共有されず、データの整合性が保てない。
- **代替案 C: ローカル開発時も常に Firestore Emulator を必須にする**
  - 不採用理由: Java / Firebase CLI のセットアップが必須となり、ちょっとした動作確認や PHPUnit の実行ハードルが上がる。`JsonFileBoardRepository` をフォールバックとして持つことでゼロ依存で開発・テストできる。

## 4. 影響とトレードオフ (Consequences)
- **メリット（Positive）**:
  - `ext-grpc` 不要で軽量・高速な FrankenPHP イメージを維持できる。
  - `HttpClientInterface` のモックにより、`FirestoreBoardRepository` 自体もネットワークなしで完全にユニットテストできる。
  - ローカル開発では `composer dev` + `npm run dev` だけで即座に全機能を動かせる。
- **デメリット・リスク（Negative / Risks）**:
  - Firestore REST API のドキュメント表現（`stringValue`, `integerValue`, `mapValue` 等）への変換コードを自前で保守する必要がある（専用マッパー関数に局所化してテストで担保する）。
- **フォローアップ**:
  - Cloud Run デプロイ時には、`roles/datastore.user` を付与したサービスアカウントと `FIRESTORE_PROJECT_ID` 環境変数を設定する。
