<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    expand-text="yes">

    <xsl:output method="html" encoding="UTF-8" indent="no" html-version="5"/>
    <xsl:mode on-no-match="shallow-skip"/>

    <xsl:param name="siteTitle" select="'XAO-PHP'"/>

    <xsl:template match="/page">
        <html lang="en">
            <head>
                <meta charset="UTF-8"/>
                <title>{$siteTitle} — {title}</title>
            </head>
            <body>
                <main data-engine="xslt3">
                    <h1>{title}</h1>
                    <xsl:apply-templates select="items/item"/>
                </main>
            </body>
        </html>
    </xsl:template>

    <xsl:template match="item">
        <p class="item" data-id="{@id}">{.}</p>
    </xsl:template>
</xsl:stylesheet>
