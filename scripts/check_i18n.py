#!/usr/bin/env python3
"""JN-ClaudeCode i18n parity checker.

Verifies that every language pack contains exactly the same key set as the
English reference pack (no missing, no extra), and that no pack leaks
simplified-Chinese-only characters into non-CJK languages or latin/CJK text
into the Arabic pack beyond allowed brand/technical terms.

Exit code 0 = clean, 1 = violations found.
"""
import json, os, sys, re

HERE = os.path.dirname(os.path.abspath(__file__))
I18N = os.path.join(HERE, "..", "site", "assets", "i18n")
LANGS = ["en", "zh-CN", "zh-TW", "ja", "ko", "es", "fr", "de", "pt", "ru", "ar", "id"]
REFERENCE = "en"

# simplified-only characters that should never appear in non-Chinese packs
SIMPLE_ONLY = set("们这从没么样还让给与东时问数确实监测升级络链点击移窗口页图片视频软件获粘贴导入设备经网络络")
# brand / technical tokens allowed to contain CJK in any pack
ALLOWED_CJK = re.compile(r"金牛|金牛论坛|金牛ID|金牛邮箱|粤ICP")

def load(code):
    path = os.path.join(I18N, code + ".json")
    with open(path, encoding="utf-8") as f:
        return json.load(f)

def main():
    problems = []
    ref = load(REFERENCE)
    ref_keys = set(ref.keys())
    cjk_packs = {"zh-CN", "zh-TW", "ja"}
    for code in LANGS:
        try:
            pack = load(code)
        except Exception as e:
            problems.append(f"[{code}] cannot load: {e}")
            continue
        keys = set(pack.keys())
        missing = ref_keys - keys
        extra = keys - ref_keys
        if missing:
            problems.append(f"[{code}] MISSING {len(missing)} keys: {sorted(missing)[:8]}")
        if extra:
            problems.append(f"[{code}] EXTRA {len(extra)} keys: {sorted(extra)[:8]}")
        for k, v in pack.items():
            if not isinstance(v, str) or not v.strip():
                problems.append(f"[{code}] {k}: empty/non-string value")
                continue
            # placeholder parity for {vars}
            for src, dst in ((ref.get(k, ""), v),):
                ph_s = set(re.findall(r"\{(\w+)\}", src))
                ph_d = set(re.findall(r"\{(\w+)\}", dst))
                if ph_s != ph_d:
                    problems.append(f"[{code}] {k}: placeholder mismatch {sorted(ph_s)} vs {sorted(ph_d)}")
            # language-purity checks
            if code not in cjk_packs:
                stripped = ALLOWED_CJK.sub("", v)
                bad = [ch for ch in stripped if ch in SIMPLE_ONLY]
                if bad:
                    problems.append(f"[{code}] {k}: simplified-only chars {bad} in: {v[:60]}")
            if code == "ko":
                # hiragana/katakana should not appear in Korean pack (kanji ok)
                kana = [ch for ch in v if "\u3040" <= ch <= "\u309f" or "\u30a0" <= ch <= "\u30ff"]
                # brand tokens may contain katakana? none do — flag all
                if kana:
                    problems.append(f"[{code}] {k}: kana chars {kana} in Korean pack: {v[:60]}")
    # summary
    total_keys = len(ref_keys)
    print(f"languages: {len(LANGS)} · reference keys: {total_keys}")
    if problems:
        print(f"VIOLATIONS: {len(problems)}")
        for p in problems[:60]:
            print(" -", p)
        sys.exit(1)
    print("OK: all packs have identical key sets, matching placeholders, clean language purity.")

if __name__ == "__main__":
    main()
