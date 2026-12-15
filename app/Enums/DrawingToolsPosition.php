<?php

namespace App\Enums;

/**
 * Side where the drawing tools stand beside the canvas.
 */
enum DrawingToolsPosition: string
{
    case Right = 'right';

    case Left = 'left';

    case Split = 'split';
}
