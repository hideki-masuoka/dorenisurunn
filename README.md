# dorenisurunn

複数の話題を画面に一覧表示し、そのうちの1つをピックアップしながら皆で話すための Web ツールです。

## 技術スタック

- **Backend**: PHP 8.5+（本番ターゲット PHP 8.6 / FrankenPHP） / Flight PHP 3
- **Frontend**: Svelte 5 / TypeScript / Vite / Scoped CSS / `qrcode`
- **Persistence**: Cloud Firestore REST API v1（ローカル開発時は `data/board.json` フォールバックまたは Firestore Emulator）
- **Quality**: PHPUnit, PHPStan (Level 8), Vitest, Testing Library, `svelte-check`, ESLint, Prettier

## セットアップ

```bash
composer install
npm install
```

## ローカル開発

### 1. ホットリロード付き開発（ローカル PHP + Vite dev server）

ターミナル 1（Vite HMR）:

```bash
npm run dev
```

ターミナル 2（Flight PHP）:

```bash
VITE_DEV_SERVER_URL=http://127.0.0.1:5173 composer dev
```

ブラウザで `http://127.0.0.1:8080` を開きます（デフォルトでは `data/board.json` に保存されます）。

### 2. Cloud Firestore / エミュレータ接続

- **Firestore Emulator**: `FIRESTORE_PROJECT_ID=demo-project FIRESTORE_EMULATOR_HOST=127.0.0.1:8080`
- **Google Cloud Run 本番**: `FIRESTORE_PROJECT_ID=<YOUR_GCP_PROJECT_ID>`（メタデータサーバーからアクセストークンを自動取得）
- **コレクションプレフィックス（任意）**: `FIRESTORE_COLLECTION_PREFIX=dorenisurunn_`（`(default)` DB を他サービスと併用する場合の衝突回避用。`scripts/deploy.sh` ではデフォルト設定済み）

### 3. コンテナ確認（Docker Compose + FrankenPHP / PHP 8.6）

```bash
docker compose up --build
```

## テスト・静的解析・リンター

```bash
# バックエンド
composer test
composer analyse

# フロントエンド
npm test
npm run check
npm run lint
npm run format:check
npm run build
```

## デプロイ（Google Cloud Run）

詳細は [working-docs/deploy-plan.md](working-docs/deploy-plan.md) を参照してください。

```bash
# ドライラン（品質チェック + コマンド確認）
GCP_PROJECT_ID=<YOUR_GCP_PROJECT_ID> ./scripts/deploy.sh --dry-run

# 本番デプロイ実行
GCP_PROJECT_ID=<YOUR_GCP_PROJECT_ID> ./scripts/deploy.sh
```
