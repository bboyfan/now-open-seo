# NOW Open SEO

給 WordPress 與 WooCommerce 的 SEO 外掛：功能完整、免費、沒有加購與追蹤，也不需要帳號。

需要 WordPress 6.7 以上、PHP 8.1 以上。授權 GPL-2.0-or-later。

## 功能

- **標題與分享**：各內容類型的範本、單篇手動值與即時預覽、Open Graph 與 X 卡片。
- **結構化資料**：組織、網站、頁面、麵包屑、文章、作者、商品、FAQ；職缺、活動、食譜、課程、在地商家、軟體、書籍、評論、影片有專用欄位。
- **爬取與網址**：sitemap、新聞 sitemap、robots.txt、llms.txt、AI 搜尋與 AI 訓練開關、IndexNow、移除分類網址前綴、轉址與 404 紀錄。
- **內容整理**：找出缺漏、重複、過長的標題與描述並直接修改；CSV 匯出匯入；寫作分析。
- **健康檢查**：每日檢查首頁、robots.txt、sitemap 並寄信通知；站內失效連結掃描。
- **WooCommerce**：商品結構化資料、Google Merchant Center、Meta 目錄與商品評論 feed、運費與退貨政策。
- **AI 助理**：內建 MCP server，可用 WordPress 帳號登入（OAuth）連接 Claude、ChatGPT；也支援官方 MCP Adapter。
- **搬家**：從 SEOPress、Yoast SEO、Rank Math 匯入內容、轉址與網站設定。

會改變網站對外輸出或接受連線的新功能，預設都是關閉的。

## 安裝

在 repo 執行 `bin/build-zip.sh` 打包出 ZIP，再從 **外掛 → 安裝外掛 → 上傳外掛** 安裝。

開發與問題回報請使用 [公開原始碼庫](https://github.com/bboyfan/now-open-seo)。本機維護筆記放在 Git 忽略的 `AGENTS.md` 或 `*.local.md`。

## 從其他 SEO 外掛搬過來

1. 備份資料庫。
2. 啟用 NOW Open SEO（原本的 SEO 外掛保持啟用時，本外掛不會輸出任何標籤）。
3. 到 **Open SEO → 工具** 匯入資料。
4. 停用原本的 SEO 外掛，檢查 **Open SEO → 設定**，抽查標題、轉址與舊網址。

原外掛的資料不會被修改，隨時可以切回。

## 回報問題

一般問題請開 GitHub issue；安全性問題請依 [SECURITY.md](SECURITY.md) 私下回報。
