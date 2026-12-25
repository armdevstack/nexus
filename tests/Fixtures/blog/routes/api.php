<?php

use App\Http\Resources\FeedItem;
use App\Http\Resources\TagSummary;
use App\Models\Tag;
use Illuminate\Support\Facades\Route;

Route::get('/api/tags', fn () => TagSummary::collection(Tag::orderBy('name')->get()));

Route::get('/api/feed', fn () => FeedItem::collection(collect([['text' => 'Welcome']])));
