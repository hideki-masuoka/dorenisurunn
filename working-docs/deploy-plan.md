# デプロイ計画書 — dorenisurunn (Google Cloud Run + Cloud Firestore)

- **作成日**: 2026-12-04
- **対象バージョン**: `v1.0.0` 以降
- **対象環境**: Google Cloud Run + Cloud Firestore（Native モード）

---

## 1. デプロイ方針・構成サマリー

| 項目 | 設定値 |
| :--- | :--- |
| **デプロイ方式** | ローカル `gcloud` CLI による手動デプロイ（`gcloud run deploy --source .`） |
| **サービス名** | `dorenisurunn` |
| **リージョン** | `asia-northeast1`（東京） |
| **公開範囲** | 一般公開（`--allow-unauthenticated`） |
| **データストア** | Cloud Firestore（Native モード / `(default)` データベース） |
| **サービスアカウント** | `dorenisurunn-run@<PROJECT_ID>.iam.gserviceaccount.com`（`roles/datastore.user` のみ付与） |
| **環境変数** | `FIRESTORE_PROJECT_ID=<PROJECT_ID>`, `FIRESTORE_COLLECTION_PREFIX=dorenisurunn_` |
| **スケーリング** | 最小インスタンス `0` / 最大インスタンス `3`（イベント開催時のみ `min=1` へ変更可） |
| **リソース** | `1 vCPU` / メモリ `512Mi` / CPU 割当: リクエスト処理中のみ（`--cpu-throttling`） |
| **ポート** | `8080`（FrankenPHP + PHP 8.6） |
| **アップロード除外** | `.gcloudignore` により `vendor/`, `node_modules/`, `tests/`, `data/`, `tmp/` 等を除外 |

---

## 2. 事前準備（初回のみ）

### 2.1 `gcloud` 認証とプロジェクト確認

```bash
gcloud auth login
gcloud config set project <YOUR_GCP_PROJECT_ID>
gcloud config list
```

### 2.2 必要な Google Cloud API の有効化

```bash
gcloud services enable \
  run.googleapis.com \
  cloudbuild.googleapis.com \
  artifactregistry.googleapis.com \
  firestore.googleapis.com
```

### 2.3 Cloud Firestore データベースの作成

未作成の場合は、`asia-northeast1` に Native モードの `(default)` データベースを作成します。

```bash
gcloud firestore databases create \
  --location=asia-northeast1 \
  --type=firestore-native
```

### 2.4 最小権限サービスアカウントの作成と権限付与

Cloud Run から Firestore のみを操作できるよう専用サービスアカウントを作成し、`roles/datastore.user` を付与します。

```bash
PROJECT_ID="<YOUR_GCP_PROJECT_ID>"

gcloud iam service-accounts create dorenisurunn-run \
  --display-name="dorenisurunn Cloud Run runtime"

gcloud projects add-iam-policy-binding "$PROJECT_ID" \
  --member="serviceAccount:dorenisurunn-run@${PROJECT_ID}.iam.gserviceaccount.com" \
  --role="roles/datastore.user"
```

---

## 3. デプロイ手順

### 推奨: デプロイスクリプトによる実行

`scripts/deploy.sh` は「ローカル品質チェック（PHPUnit / PHPStan / Vitest / svelte-check / ESLint / Prettier）→ Cloud Run デプロイ → `/health` および `/` のスモークテスト」を一括実行します。

```bash
# 事前確認（ドライラン：品質チェックと実行コマンド表示のみ）
GCP_PROJECT_ID=<YOUR_GCP_PROJECT_ID> ./scripts/deploy.sh --dry-run

# 本番デプロイ実行
GCP_PROJECT_ID=<YOUR_GCP_PROJECT_ID> ./scripts/deploy.sh

# イベント開催中などコールドスタートを抑えたい場合（min=1）
CLOUD_RUN_MIN_INSTANCES=1 GCP_PROJECT_ID=<YOUR_GCP_PROJECT_ID> ./scripts/deploy.sh
```

※ `gcloud config set project` 済みの場合は `GCP_PROJECT_ID=...` を省略できます。

### 参考: 手動コマンドで直接実行する場合

```bash
PROJECT_ID="<YOUR_GCP_PROJECT_ID>"

gcloud run deploy dorenisurunn \
  --project="$PROJECT_ID" \
  --region=asia-northeast1 \
  --source=. \
  --allow-unauthenticated \
  --service-account="dorenisurunn-run@${PROJECT_ID}.iam.gserviceaccount.com" \
  --set-env-vars="FIRESTORE_PROJECT_ID=${PROJECT_ID},FIRESTORE_COLLECTION_PREFIX=dorenisurunn_" \
  --port=8080 \
  --cpu=1 \
  --memory=512Mi \
  --min-instances=0 \
  --max-instances=3 \
  --cpu-throttling
```

---

## 4. デプロイ後の確認チェックリスト

- [ ] `GET <SERVICE_URL>/health` が HTTP `200`・`{"status":"ok"}`・`Cache-Control: no-store` を返すこと
- [ ] `GET <SERVICE_URL>/` が HTTP `200` で表示され、新規テーマ作成フォームが描画されること
- [ ] 新規テーマ作成 → `/themes/<id>` へ遷移し、Firestore に永続化されること
- [ ] 話題の投稿（画像添付含む）・編集・削除・拍手型イイネ・ステータス変更・コメント投稿が動作すること
- [ ] 「QRコードでシェア」および「プロジェクタ表示（3〜5列切替・フォーカス枠）」が正常に動作すること
- [ ] レスポンスヘッダに `X-Content-Type-Options: nosniff` / `X-Frame-Options: DENY` が付与されていること

---

## 5. ロールバック手順

万一デプロイ後に不具合が発生した場合は、Cloud Run のトラフィックを直前の正常なリビジョンへ即時切り戻します。

```bash
# リビジョン一覧を確認
gcloud run revisions list \
  --service=dorenisurunn \
  --region=asia-northeast1

# 正常なリビジョンへ 100% トラフィックを戻す
gcloud run services update-traffic dorenisurunn \
  --region=asia-northeast1 \
  --to-revisions=<PREVIOUS_REVISION_NAME>=100
```

---

## 6. コスト管理・運用ガードレール

1. **予算アラートの設定（推奨）**
   - Google Cloud Console の「お支払い → 予算とアラート」で、月額しきい値（例: 500円 / 1,000円）のアラート通知を設定します。
2. **Artifact Registry のクリーンアップポリシー（推奨）**
   - `--source .` によるデプロイを重ねると `cloud-run-source-deploy` リポジトリに古いコンテナイメージが蓄積し、無料枠（0.5 GB）を超える可能性があります。
   - Artifact Registry のクリーンアップポリシーで「最新 3 世代のみ保持・それ以外は削除」を設定しておくとストレージ課金を防げます。
3. **イベント終了後の `min-instances` 戻し**
   - イベント中に `CLOUD_RUN_MIN_INSTANCES=1` にした場合は、終了後に `0` へ戻してアイドル課金を防止します。
4. **ログ確認**
   ```bash
   gcloud run services logs read dorenisurunn --region=asia-northeast1 --limit=50
   ```
