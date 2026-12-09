<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeArticle extends Model
{
    /** @var list<string> */
    protected $fillable = ['slug', 'title', 'content'];
}
