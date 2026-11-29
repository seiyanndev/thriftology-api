<?php

namespace App;

/**
 * Where an item is in its resale life.
 */
enum ItemStatus: string
{
    case Draft = 'draft';
    case Listed = 'listed';
    case Sold = 'sold';
}
