<?php

namespace App\Enums;

/**
 * Whether a step of a Telephone chain asks for a drawing or a description (see `GameTelephoneStep`).
 */
enum GameTelephoneStepKind: string
{
    case Draw = 'draw';

    case Describe = 'describe';
}
