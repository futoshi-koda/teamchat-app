#!/usr/bin/env bash
# implementer サブエージェント専用の PreToolUse フック（Bash）。
# git の状態を変える操作と gh を止める。commit・push・PR はメインの仕事（open-pr スキル）。
#
# なぜフックか: settings.local.json が git add / git commit / gh pr を allow しているため、
# 許可設定だけでは実装担当の commit を止められない。permissions.deny に入れるとメインにも効く。
# frontmatter の disallowedTools は、パターンを書いても Bash ツールごと外れてしまう。
#
# 入力は stdin の JSON（tool_input.command を含む）。jq が無い環境でも動くよう、JSON を丸ごと grep する。
# 安全の境界ではなく、うっかりを止める柵。exit 2 で止め、stderr をエージェントに返す。
input=$(cat)

if printf '%s' "$input" | grep -Eq '(git +(commit|add|push|checkout|switch|reset|restore|stash|merge|rebase|clean|rm|branch|tag)\b|\bgh +(pr|issue|api|repo|release))'; then
    echo "implementer は git の状態を変える操作と gh を使わない（コミット・ブランチ・PR はメインの仕事）。git status・git diff・git log は使える。続きは報告に書いて、メインに任せる。" >&2
    exit 2
fi

exit 0
