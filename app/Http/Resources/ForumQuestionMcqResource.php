<?php

namespace App\Http\Resources;

use App\Models\ForumAnswer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ForumQuestionMcqResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */

    public function toArray(Request $request): array
    {
        $selectedCount = $this->answers()
            ->where('is_deleted', 0)
            ->distinct()
            ->count('user_id');

        $totalResponses = ForumAnswer::where(
            'forum_question_id',
            $this->forum_question_id
        )
            ->whereNotNull('forum_question_mcqs')
            ->where('is_deleted', 0)
            ->distinct()
            ->count('user_id');

        $percentage = $totalResponses > 0
            ? round(($selectedCount / $totalResponses) * 100, 2)
            : 0;

        $is_selected = $this->answers()
            ->where('user_id', auth()->id())
            ->where('is_deleted', 0)
            ->exists();

        return [
            'id' => $this->id,
            'forum_question_id' => $this->forum_question_id,
            'option' => $this->option,
            'is_correct' => (bool) $this->is_correct,
            'selected_count' => $selectedCount,
            'percentage' => $percentage,
            'is_selected' => $is_selected,
        ];
    }
}
