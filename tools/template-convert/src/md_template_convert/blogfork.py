"""Adapt the four journal templates and WindPress volumes to Metal Divider."""

from __future__ import annotations

import re
from pathlib import Path

FACES = {
    "blog_index.html": "blog-index.css",
    "blog_single.html": "blog.css",
    "category_archive.html": "blog-category.css",
    "search.html": "blog-search.css",
}
OUTPUT = {
    "blog_index.html": "blog-index.html",
    "blog_single.html": "blog-single.html",
    "category_archive.html": "blog-category.html",
    "search.html": "blog-search.html",
}
ASSETS = Path(__file__).resolve().parents[2] / "assets"
JOURNAL_TARGET = "blog-index.css"
JOURNAL_FACES_SELECTOR = ":is(#md-blog-index,#md-blog-category,#md-blog-search)"

HTML_RULES = {
    "linker-journal": "md-journal",
    "Linker Journal": "Metal Divider Journal",
    'aria-hidden="true">L</span>': 'aria-hidden="true">M</span>',
    'href="/faq-download/"': 'href="/faqs/"',
    "FAQ & documents": "FAQs",
    'href="/products/"': 'href="/patterns/"',
    ">Products<": ">All patterns<",
    'href="/solution-configurator/"': 'href="/inquiry/"',
    "Open the Solution Configurator": "Start an inquiry",
    "From reading to a system plan.": "From reading to a project quote.",
    "Technical guidance for installers and EPCs.": "Technical guidance for architects, contractors, and dealers.",
    'name="journal_title"': 'name="title"',
    # LiveCanvas strips ="" before it expands shortcodes. WordPress also accepts "0" as false.
    '[lc_get_cats title_li="Topics"': '<div class="categories"><p>Topics</p>[lc_get_cats title_li="0"',
    'use_desc_for_title="0"]': 'use_desc_for_title="0" show_option_none="0" hide_title_if_empty="1"]</div>',
    '[lc_the_pagination screen_reader_text="Page navigation"]': "[lc_the_pagination]",
    "[linker_blog_post_categories]": '<loop type="taxonomy_term" taxonomy="category" post="current"><a href="{Field url}"><field name="title"></field></a></loop>',
    '[linker_blog_author view="byline"]': "<span>Foshan Engineering Desk · Metal Divider</span>",
    'date_format="M j, Y"': 'date_format="Y-m-d"',
    '[linker_blog_share class="reader-share-links"]': '[lc_the_sharing class="reader-share-links"]',
    '[linker_contact_invitation surface="article"]</div>': '</div>[lc_get_partial slug="md-inquiry-cta"]',
    'class="lc-block tv-blog-single-content"': 'class="lc-block tv-blog-single-content" data-journal-content',
    'class="tv-blog-single-map-nav"': 'class="tv-blog-single-map-nav" data-journal-toc',
    '<span aria-hidden="true">←</span>Back to blog': '<span class="md-icon-directional" aria-hidden="true">←</span> Back to blog',
    'class="journal-content "': 'class="journal-content"',
}

COLOR_TOKENS = {
    "ink-deep": "ink-primary",
    "ink-muted-deep": "ink-secondary",
    "canvas-white": "bg-card",
    "color-line": "border",
    "line-journal": "border",
    "neutral-50": "bg-page",
    "neutral-100": "bg-band",
    "neutral-200": "border",
    "neutral-300": "line-strong",
    "neutral-500": "ink-secondary",
    "neutral-600": "ink-secondary",
    "teal-50": "gold-soft",
    "teal-100": "bg-band",
    "teal-600": "accent",
    "teal-700": "gold-ink",
    "teal-800": "accent-hover",
    "teal-900": "gold-ink",
    "font-display": "font-sans",
    "font-sans": "font-sans",
    "font-editorial": "font-display",
}

LENGTH_TOKENS = {
    "size-micro": ".75rem",
    "size-sm": ".875rem",
    "space-1": ".25rem",
    "space-2": ".5rem",
    "space-3": ".75rem",
    "space-4": "1rem",
    "space-5": "1.5rem",
    "space-6": "2rem",
    "space-7": "3rem",
    "space-8": "4rem",
    "radius-sm": "4px",
    "radius-md": "8px",
    "radius-lg": "12px",
    "radius-card": "18px",
    "radius-panel": "22px",
    "radius-round": "999px",
    "control-height": "2.75rem",
    "focus-ring": "2px solid var(--md-accent)",
    "focus-offset": "2px",
}


def _face_ids(text: str) -> str:
    return re.sub(r"tv-blog-([a-z-]+?)-v1\b", r"md-blog-\1", text).replace(
        "tv-blog-", "md-blog-"
    )


def _fragment(name: str) -> str:
    return (ASSETS / (name + ".html")).read_text(encoding="utf-8").strip()


def _cover(size: str, sizes: str, eager: bool = False) -> str:
    """Use the post's WordPress image, or the engineering drawing from the factory."""
    loading = 'loading="eager" fetchpriority="high"' if eager else 'loading="lazy"'
    photo = "/wp-content/uploads/2026/12/doc-cad-blueprints-01"
    srcset = ", ".join(
        f"{photo}-{width}w.webp {width}w" for width in (480, 768, 1024, 1536, 1920)
    )
    return (
        f'<if field="image"><img src="{{Field image_url size=\'{size}\'}}" '
        f'srcset="{{Field image_srcset size=\'{size}\'}}" sizes="{sizes}" alt="{{Field image_alt}}" {loading}>'
        f'<else><img src="{photo}-768w.webp" srcset="{srcset}" sizes="{sizes}" '
        f'width="768" height="512" alt="Engineering drawing under review" {loading} decoding="async"></else></if>'
    )


def _template(name: str, html: str) -> str:
    # The native Metal Divider search face uses one contextual results loop.
    if name == "search.html":
        journal = html.split('<if check="{Url query=post_type}" value="post">', 1)[1]
        journal, _site_search = journal.split("\n<else>\n<section", 1)
        html = '<tangible class="live-refresh">\n' + journal.strip() + "\n</tangible>"
        html = html.replace(
            '<if field="image"><field name="linker_search_image"></field><else><span class="journal-image-fallback" aria-hidden="true"></span></else></if>',
            _cover(
                "medium_large",
                "(min-width: 1000px) 40vw, (min-width: 640px) 50vw, 104px",
            ),
        )
    if name == "category_archive.html":
        html = re.sub(
            r'<loop type="taxonomy_term" taxonomy="category" terms="current">.*?</loop>',
            '<p class="journal-eyebrow">Metal Divider Journal</p><h1>[lc_the_archive_title strip_label="1"]</h1>',
            html,
            count=1,
            flags=re.S,
        )
    if name == "blog_single.html":
        html = html.replace("[linker_blog_related_posts]", _fragment("journal-related"))
        html = re.sub(
            r"\[linker_blog_author role=[^\]]+\]",
            _fragment("journal-engineering-desk"),
            html,
        )
        html = re.sub(
            r"\[linker_contact_link [^\]]+\]",
            '<a class="md-blog-single-btn-primary-lg" href="/inquiry/">Start an inquiry <span class="md-icon-directional" aria-hidden="true">→</span></a>',
            html,
        )
        # Keep navigation labels in template text so all locales translate them.
        html = re.sub(
            r"\[lc_the_(previous|next)_post_link[^\]]*\]",
            lambda m: (
                f'<div class="reader-adjacent-item"><span class="reader-adjacent-label">{m[1].capitalize()} post</span>'
                f'[lc_the_{m[1]}_post_link class="md-blog-single-nav-link" format="%link"]</div>'
            ),
            html,
        )
    else:
        archive = _fragment(
            "journal-pattern-search"
            if name == "search.html"
            else "journal-specifications"
        )
        html = re.sub(
            r'<div class="journal-empty">.*?</div>(?=</if>)',
            lambda _: archive,
            html,
            flags=re.S,
        )

    html = re.sub(r"<!--.*?-->|<script\b[^>]*>.*?</script>", "", html, flags=re.S)
    for old, new in HTML_RULES.items():
        html = html.replace(old, new)
    html = re.sub(
        r'<shortcode linker_blog_cover_image post="\{Field id\}" size="([^"]+)" sizes="([^"]+)"([^>]*)/>',
        lambda m: _cover(m[1], m[2], 'eager="1"' in m[3]),
        html,
    )
    html = re.sub(
        r'name="s"(?: value="[^"]*")?', 'name="s" value="[md_search_value]"', html
    )
    html = re.sub(r'([^\s>])(<span aria-hidden="true">↗)', r"\1 \2", html)
    return re.sub(r"[ \t]+\n", "\n", _face_ids(html)).strip() + "\n"


def fork_templates(source: Path, target: Path) -> list[Path]:
    written = []
    for name, out_name in OUTPUT.items():
        html = (source / "livecanvas" / name).read_text(encoding="utf-8")
        out = target / "livecanvas" / out_name
        out.write_text(_template(name, html), encoding="utf-8")
        written.append(out)
    return written


def restate_at_root(css: str) -> str:
    """Resolve the reference's rem at 16px before landing on a 10px root."""
    return re.sub(
        r"(?<![\w.])(\d*\.?\d+)rem\b",
        lambda m: f"{float(m[1]) * 16:g}px",
        css,
    )


def _transform(css: str) -> str:
    css = re.sub(r"/\*.*?\*/\s*", "", css, flags=re.S)
    # The local engineering card links directly to the inquiry page.
    css = re.sub(
        r"#tv-blog-single-v1 \.reader-author-cta:focus-visible,.*?(?=#tv-blog-single-v1 \.reader-share \{)",
        "",
        css,
        flags=re.S,
    )
    css = re.sub(
        r"^.*\.cat-item > a:is\(\[href\$=.*?\)::before[^\n]*\n", "", css, flags=re.M
    )
    css = re.sub(
        r"^.*(?:\.linker-article-|\.reader-author-(?:byline|identity|role|facts)|\.journal-result-(?:sku|summary))[^\n]*\n",
        "",
        css,
        flags=re.M,
    )
    css = _face_ids(css)
    for token, local in COLOR_TOKENS.items():
        css = css.replace(f"var(--proto-{token})", f"var(--md-{local})")
    for token, length in LENGTH_TOKENS.items():
        css = css.replace(f"var(--proto-{token})", length)
    rules = {
        "var(--lk-header-h)": "var(--md-header-h, 86px)",
        "var(--lk-toolbar-offset, 0px)": "var(--wp-admin--admin-bar--height, 0px)",
        "background: #fff;": "background: var(--md-bg-card);",
        "background: var(--md-gold-ink);": "background: var(--md-accent);",
        "rgba(8,24,21,": "rgba(28,27,24,",
        "color: #e2eeeb;": "color: var(--md-bg-band);",
        "border-left": "border-inline-start",
        "padding-left": "padding-inline-start",
        "text-align: left": "text-align: start",
        "border-radius: 0 12px 12px 0;": "border-start-end-radius: 12px; border-end-end-radius: 12px;",
        "font-family: var(--md-font-sans); font-size: clamp(1.5rem,2.2vw,2rem);": "font-family: var(--md-font-display); font-size: clamp(1.5rem,2.2vw,2rem);",
        ".reader-adjacent > a": ".reader-adjacent-item",
        'a[aria-current="page"] { background: var(--md-accent);': ':is(a[aria-current="page"],.current-cat > a) { background: var(--md-accent);',
    }
    for old, new in rules.items():
        css = css.replace(old, new)
    return restate_at_root(css.strip()) + "\n"


def journal_geometry(source: Path) -> str:
    tokens = (source / "windpress/tokens.css").read_text(encoding="utf-8")
    declarations = re.findall(r"^[ \t]*(--journal-[\w-]+:[^;]+;)", tokens, flags=re.M)
    if not declarations:
        raise SystemExit(
            f"no --journal-* declarations in {source / 'windpress/tokens.css'}"
        )
    body = "".join(f"  {declaration}\n" for declaration in declarations)
    return restate_at_root(f"{JOURNAL_FACES_SELECTOR} {{\n{body}}}\n")


def fork_volumes(source: Path, target: Path) -> list[Path]:
    written = []
    for volume in FACES.values():
        css = _transform((source / "windpress" / volume).read_text(encoding="utf-8"))
        if volume == JOURNAL_TARGET:
            shared = (source / "windpress/journal.css").read_text(encoding="utf-8")
            css += (
                "\n/* The shared journal layout */\n"
                + journal_geometry(source)
                + _transform(shared)
            )
        appendix = ASSETS / volume.replace(".css", ".append.css")
        if appendix.is_file():
            css += "\n" + appendix.read_text(encoding="utf-8").strip() + "\n"
        out = target / "windpress" / volume
        out.write_text(css, encoding="utf-8")
        written.append(out)
    return written
