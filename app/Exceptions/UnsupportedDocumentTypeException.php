<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Only TXT, PDF and DOCX documents are supported.
 */
class UnsupportedDocumentTypeException extends RuntimeException
{
    //
}
