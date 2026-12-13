#!/usr/bin/env bash
# Phát hành bản mới: scripts/release.sh 2.0.1
#  1. đổi Version ở header + PDLFN_VERSION, 2. kiểm CHANGELOG có mục "## 2.0.1", 3. lint, commit, tag, push.
# GitHub Actions dựng zip + Release → các site thấy cập nhật trong WP (đệm ≤ 6 giờ, bấm "Kiểm tra cập nhật" để thấy ngay).
set -euo pipefail
cd "$(dirname "$0")/.."
VER="${1:?Cách dùng: scripts/release.sh X.Y.Z}"
[[ "$VER" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Phiên bản phải dạng X.Y.Z"; exit 1; }
grep -q "^## $VER" CHANGELOG.md || { echo "Thêm mục '## $VER' vào CHANGELOG.md trước."; exit 1; }
git diff --quiet HEAD -- . ':!CHANGELOG.md' || { echo "Còn thay đổi chưa commit (ngoài CHANGELOG)."; exit 1; }
sed -i '' -E "s/^( \* Version:[[:space:]]+).*/\1$VER/" pdl-form-notify.php
sed -i '' -E "s/define\( 'PDLFN_VERSION', '[^']+' \)/define( 'PDLFN_VERSION', '$VER' )/" pdl-form-notify.php
find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l >/dev/null
git add pdl-form-notify.php CHANGELOG.md
git commit -m "release: v$VER"
git tag "v$VER"
git push origin main "v$VER"
echo "Đã đẩy v$VER — theo dõi: gh run watch"
