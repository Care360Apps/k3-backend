<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TrainingCatalogueController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'provider' => ['nullable', Rule::in(['cnu', 'speakout'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $query = Course::query()->where('is_published', true)->whereIn('provider', ['cnu', 'speakout']);
        if (!empty($filters['provider'])) {
            $query->where('provider', $filters['provider']);
        }
        if (!empty($filters['search'])) {
            $query->where('title', 'like', '%'.addcslashes($filters['search'], '%_\\\\').'%');
        }
        $courses = $query->select(['id','title','summary','image','duration','amount','provider'])
            ->orderBy('title')->orderBy('id')->paginate(12)->appends($filters);
        return view('website.trains', compact('courses', 'filters'));
    }
}
