# 《步步向光｜生命卡點探照燈》工程師技術交接資料包

**交接日期：** 2026-11-04  
**狀態：** 可操作的私人測試版；未正式發布，題庫仍為草案，請勿視為正式學員版。  
**對應版本：** Git `main`，commit `f3726d60e76d78b76c38aa36e4162ae27d4ebe92`  
**程式庫版本：** `0.1.0`  

## 快速摘要

這是一個手機優先的繁體中文五階探索 Web App，採 **React 19 + TypeScript 5.9 + Vite 7**。它是純前端靜態網站：沒有後端伺服器、資料庫、API、管理後台或環境變數需求。學員答案以瀏覽器 Web Crypto 加密後保存在該瀏覽器的本機 `localStorage`；恢復密碼不保存、不傳送到伺服器。

目前題庫 JSON 標示為 `DRAFT_NOT_TESTED`，包含 **5 階、95 題、529 個選項**。Excel 是核對參考，不是執行時資料來源。原始 JSON、使用者核准的測試版覆寫、程式碼及 Excel 均隨包提供；正式內容與方法仍需內容負責人確認。

## 資料包內容

- `source/`：由目前 `main` commit 匯出的完整追蹤原始碼、題庫、測試、圖片、SVG、設定與歷史驗收文件；沒有包含 `node_modules`。
- `dist/`：對應此版本的靜態建置成品，可供工程師先行預覽／部署至自己的測試主機。
- `reference/`：原始 JSON 附件（原附件副檔名為 `.txt`，內容是 JSON）、原 Excel 題庫總表，以及早期相容性初檢報告（歷史文件，須以最新版程式和驗收報告為準）。
- `git/project-history.bundle`：Git 完整歷史、目前 `main` 及備份標籤，可還原成一般 Git 工作目錄。
- `docs/`：架構／隱私、題庫格式與分支、建置部署／網站整合、版本狀態與限制的維護說明。

原始碼與附件均以 ZIP 內目錄保留；SHA-256 清單位於資料包根目錄的 `SHA256SUMS.txt`。

## 快速安裝、測試與建置

需求：Node.js `^20.19.0` 或 `>=22.12.0`、pnpm `11.25.0`（`package.json` 已固定套件管理器版本）。在 `source/` 目錄執行：

```bash
corepack enable
corepack prepare pnpm@11.25.0 --activate
pnpm install --frozen-lockfile
pnpm check
pnpm test
pnpm build
pnpm dev
```

開發伺服器預設監聽 `3000`。靜態生產輸出為 `source/dist/`；本資料包另附一份建置好的 `dist/`。請勿把 `node_modules` 或含個人回答的瀏覽器資料包進發佈檔。

如工程師希望取回完整 Git 歷史：

```bash
git clone git/project-history.bundle lightmap
cd lightmap
```

Clone 後可用 `git branch --all`、`git tag -l` 檢視 `main` 與備份標籤。Git bundle 不包含遠端帳密／Manus 專案權限，也不會自動連到任何外部 GitHub。

## 快速導覽

- 系統、個資與本機加密：[docs/01_架構與隱私.md](docs/01_架構與隱私.md)
- 題庫 JSON、分支機制、核准覆寫：[docs/02_題庫格式與分支維護.md](docs/02_題庫格式與分支維護.md)
- 安裝、測試、靜態部署與官方站整合：[docs/03_建置整合與部署.md](docs/03_建置整合與部署.md)
- 已完成、待驗收與限制：[docs/04_版本狀態與已知限制.md](docs/04_版本狀態與已知限制.md)

## 預覽與發布狀態

目前版本只在原 Manus 專案的 **Preview** 中供授權成員檢視，並未公開發布。Preview 是平台管理的專案預覽，不是可保證對外開放的正式網址；外部工程師可由專案擁有者授予專案存取，或在取得此資料包後自行於本機 `pnpm dev` 啟動。**本交接資料不包含公開預覽網址，也未觸發重新部署或 Publish。**
