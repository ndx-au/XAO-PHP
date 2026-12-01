<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    expand-text="yes">

  <xsl:output method="html" html-version="5" encoding="UTF-8" indent="yes"/>
  <xsl:mode on-no-match="shallow-skip"/>

  <xsl:param name="siteTitle" select="'XAO-PHP Reference Catalog'"/>
  <xsl:param name="activeCategory" select="''"/>
  <xsl:param name="requestTag" select="''"/>

  <xsl:template match="/catalog">
    <html lang="en">
      <head>
        <meta charset="UTF-8"/>
        <title>{$siteTitle}</title>
      </head>
      <body data-request-tag="{$requestTag}">
        <header>
          <h1>{$siteTitle}</h1>
          <nav>
            <a href="/">All</a> |
            <a href="/catalog?category=core">Core</a> |
            <a href="/catalog?category=data">Data</a> |
            <a href="/catalog?category=presentation">Presentation</a> |
            <a href="/catalog?category=runtime">Runtime</a> |
            <a href="/catalog.xml">XML Feed</a>
          </nav>
        </header>
        <main>
          <xsl:if test="$activeCategory != ''">
            <p class="filter">Category: {$activeCategory}</p>
          </xsl:if>
          <ul class="catalog-list">
            <xsl:apply-templates select="item"/>
          </ul>
        </main>
      </body>
    </html>
  </xsl:template>

  <xsl:template match="item">
    <li data-slug="{slug}" data-category="{category}">
      <h2><a href="/catalog/{slug}">{title}</a></h2>
      <p>{summary}</p>
    </li>
  </xsl:template>
</xsl:stylesheet>
