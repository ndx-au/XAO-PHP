<?php

declare(strict_types=1);

namespace Xao\Exceptions;

/**
 * Structured exception thrown by native or external XSLT transformation drivers.
 * Extends TransformException so front controllers and callers catching either
 * TransformException or XsltTransformException handle failures uniformly.
 */
class XsltTransformException extends TransformException
{
}
