<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    expand-text="yes">

  <xsl:output method="html" html-version="5" encoding="UTF-8" indent="yes"/>
  <xsl:mode on-no-match="shallow-skip"/>

  <xsl:param name="siteTitle" select="'XAO-PHP Reference Catalog'"/>

  <xsl:template match="/error">
    <html lang="en">
      <head>
        <meta charset="UTF-8"/>
        <title>Error {status} — {$siteTitle}</title>
      </head>
      <body>
        <main class="error-page" data-status="{status}" data-code="{code}">
          <h1>Error {status}</h1>
          <p>{message}</p>
          <p><a href="/">Return to catalog</a></p>
        </main>
      </body>
    </html>
  </xsl:template>
</xsl:stylesheet>
