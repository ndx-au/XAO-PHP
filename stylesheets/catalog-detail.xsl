<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    expand-text="yes">

  <xsl:output method="html" html-version="5" encoding="UTF-8" indent="yes"/>
  <xsl:mode on-no-match="shallow-skip"/>

  <xsl:param name="siteTitle" select="'XAO-PHP Reference Catalog'"/>
  <xsl:param name="csrfToken" select="''"/>
  <xsl:param name="flashMessage" select="''"/>

  <xsl:template match="/catalog_detail">
    <xsl:variable name="item" select="items/item[1]"/>
    <html lang="en">
      <head>
        <meta charset="UTF-8"/>
        <title>{$item/title} — {$siteTitle}</title>
      </head>
      <body>
        <header>
          <p><a href="/">Back to {$siteTitle}</a></p>
          <h1>{$item/title}</h1>
          <p class="meta">Slug: {$item/slug} | Category: {$item/category}</p>
        </header>
        <main>
          <xsl:if test="$flashMessage != ''">
            <p class="flash">{$flashMessage}</p>
          </xsl:if>
          <section class="summary">
            <p>{$item/summary}</p>
            <p>{$item/body}</p>
          </section>
          <section class="notes">
            <h2>Notes ({count(notes/note)})</h2>
            <ul class="note-list">
              <xsl:apply-templates select="notes/note"/>
            </ul>
            <form method="post" action="/catalog/{$item/slug}/notes">
              <input type="hidden" name="csrf_token" value="{$csrfToken}"/>
              <label>Author <input type="text" name="author" required="required"/></label>
              <label>Note <input type="text" name="note" required="required"/></label>
              <button type="submit">Add Note</button>
            </form>
          </section>
        </main>
      </body>
    </html>
  </xsl:template>

  <xsl:template match="note">
    <li>
      <strong>{author}</strong>: {note}
    </li>
  </xsl:template>
</xsl:stylesheet>
