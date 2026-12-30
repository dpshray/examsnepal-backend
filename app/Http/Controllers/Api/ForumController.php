<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ForumQuestion\ReplyResource;
use App\Http\Resources\ForumQuestionCollection;
use App\Http\Resources\ForumQuestionResource;
use Illuminate\Http\Request;
use App\Models\ForumQuestion;
use App\Models\ForumAnswer;
use App\Models\ForumQuestionAnswerReport;
use App\Models\ForumQuestionMcq;
use App\Models\StudentProfile;
use App\Models\UserBlocked;
use App\Traits\PaginatorTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @OA\Info(
 *     title="ExamsNepal  API",
 *     version="1.0.0",
 *     description="API Endpoints for Forum Questions"
 * )
 *
 * @OA\Server(
 *     url="https://api.examsnepal.dworklabs.com/api/",
 *     description="Localhost API Server 1"
 * ),
 * @OA\Server(
 *     url="/api/",
 *     description="Localhost API Server 2"
 * ),
 * @OA\Server(
 *     url="http://192.168.100.23:8000/api/",
 *     description="Localhost API Server 3"
 * ),
 * @OA\Server(
 *     url="http://127.0.0.1:8000/api/",
 *     description="Localhost API Server 4"
 * )
 *
 * @OA\Tag(
 *     name="Forum",
 *     description="API Endpoints for Managing Forum Questions"
 * )
 */

class ForumController extends Controller
{
    use PaginatorTrait;
    // Private method to check authentication and fetch student profile
    private function getAuthenticatedStudentProfile()
    {
        $user = Auth::guard('api')->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $studentProfile = StudentProfile::find($user->id);

        if (!$studentProfile) {
            return response()->json(['message' => 'Student profile not found'], 404);
        }

        return $studentProfile;
    }

    /**
     * @OA\Get(
     *     path="/student/questions",
     *     tags={"Forum"},
     *     summary="Fetch all questions based on the user's stream",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         required=false,
     *         description="pagination",
     *         @OA\Schema(
     *             type="string",
     *             example="1"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="List of questions"
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthorized"
     *     )
     * )
     */


    public function fetchQuestions()
    {
        $user = Auth::guard('api')->user();

        // Users that I blocked
        $blockedByMe = UserBlocked::where('student_id', $user->id)
            ->pluck('blocked_id');

        // Users who blocked me
        $blockedMe = UserBlocked::where('blocked_id', $user->id)
            ->pluck('student_id');

        // Both directions
        $blockedUsers = $blockedByMe
            ->merge($blockedMe)
            ->unique()
            ->values()
            ->toArray();

        $questions = ForumQuestion::where('exam_type_id', $user->exam_type_id)
            ->where('deleted', 0)

            // Hide questions from blocked users.
            // Admin-created questions have user_id = null.
            ->where(function ($query) use ($blockedUsers) {
                $query->whereNull('user_id')
                    ->orWhereNotIn('user_id', $blockedUsers);
            })

            ->with([
                'studentProfile',
                'admin',
                'mcqs',
                'answers' => function ($query) use ($blockedUsers) {
                    $query->whereNotIn('user_id', $blockedUsers)
                        ->with('studentProfile');
                }
            ])

            ->withCount([
                'answers' => function ($query) use ($blockedUsers) {
                    $query->whereNotIn('user_id', $blockedUsers);
                }
            ])

            ->orderByDesc('id')
            ->paginate(4);

        $data = $this->setupPagination(
            $questions,
            ForumQuestionCollection::class
        );

        return response()->json($data);
    }


    /**
     * @OA\Get(
     *     path="/student/myquestions",
     *     tags={"Forum"},
     *     summary="Fetch all questions created by me",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         required=false,
     *         description="pagination",
     *         @OA\Schema(
     *             type="integer",
     *             example="1"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="List of questions created by me"
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthorized"
     *     )
     * )
     */

    public function fetchMyQuestions()
    {
        $user = Auth::guard('api')->user();

        // Fetch questions where the stream matches the student's exam_type
        $questions = ForumQuestion::where('user_id', $user->id)
            ->with(['studentProfile', 'answers.studentProfile', 'mcqs'])
            ->withCount('answers')
            ->where('deleted', '0') // Only fetch non-deleted questions
            ->orderBy('id', 'DESC')
            ->paginate();

        $data = $this->setupPagination($questions, ForumQuestionCollection::class);

        return response()->json($data);
    }
    // Method to fetch questions by substream
    public function fetchQuestionsBySubstream($subStream)
    {
        $studentProfile = $this->getAuthenticatedStudentProfile();

        if ($studentProfile instanceof \Illuminate\Http\JsonResponse) {
            return $studentProfile; // Return the unauthorized or not found response
        }
        // Fetch questions where the substream matches the provided substream
        $questions = ForumQuestion::where('stream', $studentProfile->exam_type) // Filter by exam_type
            ->where('substream', $subStream) // Filter by substream
            ->where('forum_questions.deleted', '0') // Only fetch non-deleted questions
            ->with(['studentProfile:id,name,email', 'answers.studentProfile:id,name,email'])
            ->withCount('answers')
            ->get();
        return response()->json($questions);
    }


    /**
     * @OA\Post(
     *     path="/student/addquestion",
     *     summary="Add a new question",
     *     description="Adds a new question to the forum for the authenticated user.",
     *     operationId="addQuestion",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             type="object",
     *             required={"question"},
     *             @OA\Property(
     *                 property="question",
     *                 type="string",
     *                 description="The question to be added.",
     *                 example="What is the best way to improve my coding skills?"
     *             ),
     *             @OA\Property(
     *                 property="mcq",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     @OA\Property(property="option", type="string", example="Option 1"),
     *                     @OA\Property(property="is_correct", type="boolean", example=true)
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Question added successfully.",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="message",
     *                 type="string",
     *                 example="Question added successfully"
     *             ),
     *             @OA\Property(
     *                 property="question",
     *                 type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="user_id", type="integer", example=123),
     *                 @OA\Property(property="question", type="string", example="What is the best way to improve my coding skills?"),
     *                 @OA\Property(property="stream", type="string", example="Computer Science"),
     *                 @OA\Property(property="deleted", type="integer", example=0)
     *             ),
     *             @OA\Property(
     *                 property="mcq",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     @OA\Property(property="option", type="string", example="Option 1"),
     *                     @OA\Property(property="is_correct", type="boolean", example=true)
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="Unauthorized",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Unauthorized")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=404,
     *         description="Student profile not found",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Student profile not found")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Validation errors",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="question",
     *                     type="array",
     *                     @OA\Items(
     *                         type="string",
     *                         example="The question field is required"
     *                     )
     *                 )
     *             )
     *         )
     *     )
     * )
     */

    // Method to add a question
    public function addQuestion(Request $request)
    {
        $user = Auth::guard('api')->user();

        $validatedData = $request->validate([
            'question' => 'required|string',
            'mcq' => 'nullable|array',
            'mcq.*.option' => 'required|string',
            'mcq.*.is_correct' => 'required|boolean'
        ]);
        $question = $validatedData['question'];
        $question = $user->forum_questions()->create([
            'question' => $validatedData['question'],
            'exam_type_id' => $user->exam_type_id,
            'created_by_admin' => false,
            'deleted' => 0,
        ]);
        if ($request->has('mcq')) {
            foreach ($request->mcq as $mcq) {
                ForumQuestionMcq::create([
                    'forum_question_id' => $question->id,
                    'option' => $mcq['option'],
                    'is_correct' => $mcq['is_correct'],
                ]);
            }
        }
        return response()->json([
            'message' => 'Question added successfully',
            'question' => $question,
        ], 201);
    }

    /**
     * @OA\Put(
     *     path="/student/questions/edit/{id}",
     *     summary="Update a question by its ID if only created Question by Authenticated user",
     *     description="Update a question created by the authenticated user. Performs validation for uniqueness, stream type, and updates the question details.",
     *     operationId="updateQuestion",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="The ID of the question to be updated",
     *         @OA\Schema(
     *             type="integer",
     *             example=1
     *         )
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         description="Request body to update the question",
     *         @OA\JsonContent(
     *             required={"question"},
     *             @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *             @OA\Property(
     *                 property="mcq",
     *                 type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="option", type="string", example="Option 1"),
     *                     @OA\Property(property="is_correct", type="boolean", example=true)
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Question updated successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question updated successfully"),
     *             @OA\Property(property="question", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="user_id", type="integer", example=1),
     *                 @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *                 @OA\Property(property="stream", type="string", example="Science"),
     *                 @OA\Property(property="deleted", type="integer", example=0),
     *             )
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="Stream type does not match for the student",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Stream type does not match for the student")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Question not found or already deleted",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question not found or already deleted")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Validation errors in the request",
     *         @OA\JsonContent(
     *             @OA\Property(property="errors", type="object",
     *                 @OA\Property(property="question", type="array",
     *                     @OA\Items(type="string", example="The question field is required.")
     *                 )
     *             )
     *         ),
     *     ),
     *     @OA\Response(
     *         response=409,
     *         description="The user has already created this question",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="You have already created this question")
     *         ),
     *     ),
     * )
     */

    public function updateQuestion(Request $request, $id)
    {
        $student = Auth::guard('api')->user();

        // Find question belonging to authenticated student
        $forum_question = $student->forum_questions()
            ->where('id', $id)
            ->where('deleted', 0)
            ->first();

        if (!$forum_question) {
            return response()->json([
                'message' => 'Question not found / already deleted / belongs to another user'
            ], 404);
        }

        // Validate request
        $validated_data = $request->validate([
            'question' => 'required|string|max:1000',
            'mcq' => 'nullable|array',
            'mcq.*.id' => 'nullable|integer',
            'mcq.*.option' => 'required|string',
            'mcq.*.is_correct' => 'required|boolean',
        ]);

        // Check duplicate question
        $existingQuestion = ForumQuestion::where('user_id', $student->id)
            ->where('question', $validated_data['question'])
            ->where('id', '!=', $id)
            ->where('deleted', 0)
            ->exists();

        if ($existingQuestion) {
            return response()->json([
                'message' => 'You have already created this question'
            ], 409);
        }

        // Verify all MCQ IDs belong to this question
        if (!empty($validated_data['mcq'])) {
            foreach ($validated_data['mcq'] as $mcq) {
                if (!empty($mcq['id'])) {
                    $exists = $forum_question->mcqs()
                        ->where('id', $mcq['id'])
                        ->exists();

                    if (!$exists) {
                        return response()->json([
                            'message' => 'MCQ not found for this question'
                        ], 404);
                    }
                }
            }
        }

        // Update question and MCQs
        DB::transaction(function () use ($forum_question, $validated_data) {

            $forum_question->update([
                'question' => $validated_data['question'],
            ]);

            if (isset($validated_data['mcq'])) {
                foreach ($validated_data['mcq'] as $mcq) {

                    if (!empty($mcq['id'])) {

                        // Update existing MCQ
                        $forum_question->mcqs()
                            ->where('id', $mcq['id'])
                            ->update([
                                'option' => $mcq['option'],
                                'is_correct' => $mcq['is_correct'],
                            ]);
                    } else {

                        // Create new MCQ
                        $forum_question->mcqs()->create([
                            'option' => $mcq['option'],
                            'is_correct' => $mcq['is_correct'],
                        ]);
                    }
                }
            }
        });

        return response()->json([
            'message' => 'Question updated successfully',
            'question' => $forum_question->refresh()->load('mcqs'),
        ], 200);
    }


    /**
     * @OA\Get(
     *     path="/student/questions/their/{id}",
     *     summary="Get a question by its ID Created By authenticated user",
     *     description="Fetch the details of a question if the authenticated user is the owner. Unauthorized access will return a 403 response.",
     *     operationId="getQuestionByTheirId",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="The ID of the question to be fetched",
     *         @OA\Schema(
     *             type="integer",
     *             example=1
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Question details fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question details"),
     *             @OA\Property(property="question", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="user_id", type="integer", example=1),
     *                 @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *                 @OA\Property(property="stream", type="string", example="Science"),
     *                 @OA\Property(property="deleted", type="integer", example=0),
     *             )
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized access, the user is not the owner of the question",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="You are not authorized to access this question")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Question not found",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question not found")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="Invalid ID format",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Invalid ID format")
     *         ),
     *     ),
     * )
     */

    public function getQuestionByTheirId($id): JsonResponse
    {
        $user = Auth::guard('api')->user();

        if (!is_numeric($id)) {
            return response()->json(['message' => 'Invalid ID format'], 400);
        }

        $question = ForumQuestion::find($id);
        // Check if the question exists
        if ($question) {
            // Check if the authenticated user is the owner
            if ($question->user_id == $user->id) {
                return response()->json([
                    'message' => 'Question details',
                    'question' => $question
                ], 200);
            } else {
                return response()->json([
                    'message' => 'You are not authorized to access this question'
                ], 403);
            }
        } else {
            return response()->json([
                'message' => 'Question not found'
            ], 404);
        }
    }
    /**
     * @OA\Get(
     *     path="/student/questions/{id}",
     *     summary="Get a question by its ID",
     *     description="Fetch the details of a specific question by its ID. Only the owner of the question can view the details.",
     *     operationId="getQuestionById",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="The ID of the question",
     *         @OA\Schema(
     *             type="integer",
     *             example=1
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Question details fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question details"),
     *             @OA\Property(property="question", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="user_id", type="integer", example=1),
     *                 @OA\Property(property="question", type="string", example="What is the capital of Nepal?"),
     *                 @OA\Property(property="stream", type="string", example="Science"),
     *                 @OA\Property(property="deleted", type="integer", example=0),
     *             )
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="Invalid ID format",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Invalid ID format")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Question not found",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question not found")
     *         ),
     *     ),
     * )
     */
    public function getQuestionById($id): JsonResponse
    {
        $user = Auth::guard('api')->user();

        if (!is_numeric($id)) {
            return response()->json(['message' => 'Invalid ID format'], 400);
        }

        $question = ForumQuestion::find($id);
        // Check if the question exists
        if ($question) {
            // Check if the authenticated user is the owner
            return response()->json([
                'message' => 'Question details',
                'question' => $question
            ], 200);
        } else {
            return response()->json([
                'message' => 'Question not found'
            ], 404);
        }
    }
    /**
     * @OA\Delete(
     *     path="/student/questions/{id}",
     *     summary="Delete a question by its ID",
     *     description="Deletes a question if the authenticated user is the owner of the question.",
     *     operationId="deleteTheirQuestionCreated",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="The ID of the question to be deleted",
     *         @OA\Schema(
     *             type="integer",
     *             example=1
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Question deleted successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Question deleted successfully")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="Unauthorized or Question not found",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Unauthorized or Question not found")
     *         ),
     *     ),
     * )
     */
    public function deleteTheirQuestionCreated($id)
    {
        // Get the currently authenticated user
        $user = Auth::guard('api')->user();
        // Find the question by its ID
        $question = ForumQuestion::find($id);
        // Check if the question exists and if the authenticated user is the owner
        if ($question && $question->user_id == $user->id) {
            // Delete the question
            $question->deleted = 1;
            $question->save();
            return response()->json(['message' => 'Question deleted successfully']);
        } else {
            return response()->json(['message' => 'Unauthorized or Question not found'], 403);
        }
    }

    // forum answers
    /**
     * @OA\Post(
     *     path="/student/answers",
     *     summary="Add an answer to a question",
     *     description="Allows authenticated students to add an answer to a specified question in the forum.",
     *     operationId="addAnswer",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             type="object",
     *             required={"question_id", "answer"},
     *             @OA\Property(
     *                 property="question_id",
     *                 type="integer",
     *                 description="ID of the question being answered.",
     *                 example=1
     *             ),
     *             @OA\Property(
     *                 property="answer",
     *                 type="string",
     *                 description="The answer to the question.",
     *                 example="To improve your coding skills, practice daily and engage with community projects."
     *             ),
     *              @OA\Property(
     *                 property="mcq_id",
     *                 type="integer",
     *                 description="The mcq_id to the question.",
     *                 example="1"
     *             ),
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Answer added successfully.",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Answer added successfully!"),
     *             @OA\Property(property="answer", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="question_id", type="integer", example=1),
     *                 @OA\Property(property="user_id", type="integer", example=123),
     *                 @OA\Property(property="answer", type="string", example="To improve your coding skills, practice daily and engage with community projects."),
     *                 @OA\Property(property="created_at", type="string", format="date-time", example="2025-03-21T12:00:00Z"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time", example="2025-03-21T12:00:00Z")
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthorized",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Unauthorized")
     *         )
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Question not found",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Question not found")
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Validation errors",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="errors", type="object",
     *                 @OA\Property(property="question_id", type="array", @OA\Items(type="string", example="The question id field is required")),
     *                 @OA\Property(property="answer", type="array", @OA\Items(type="string", example="The answer field is required"))
     *             )
     *         )
     *     )
     * )
     */
    public function addAnswer(Request $request)
    {
        // Validate the request input
        $validated = $request->validate([
            'question_id' => 'required|exists:forum_questions,id',
            'mcq_id' => 'required_if:answer,null|exists:forum_question_mcqs,id',
            'answer' => 'required_if:mcq_id,null|string',
        ]);

        // Get the authenticated user's ID
        $userId = Auth::guard('api')->id();

        try {
            // Create and store the answer
            $answer = ForumAnswer::create([
                'forum_question_id' => $validated['question_id'],
                'user_id' => $userId,
                'answer' => $validated['answer'] ?? null,
                'forum_question_mcqs' => $validated['mcq_id'] ?? null,
            ]);

            // Return a success response
            return response()->json([
                'message' => 'Answer added successfully!',
                'answer' => $answer,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'An error occurred while adding the answer.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/forum-question-view-increment/{id}",
     *     tags={"Forum"},
     *     summary="Forum question view incrementor",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="question id",
     *         @OA\Schema(
     *             type="integer",
     *             example="1"
     *         )
     *     ),
     *     @OA\Response(
     *     response=200,
     *     description="View incremented successfully",
     *     @OA\JsonContent(
     *         type="object",
     *         @OA\Property(property="status", type="boolean", example=true),
     *         @OA\Property(property="data", type="string", nullable=true, example=null),
     *         @OA\Property(property="message", type="string", example="view incremented")
     *     )
     *     )
     * )
     */
    public function incrementForumQuestionView(Request $request, $id)
    {
        $user_id = Auth::id();
        try {
            $question = ForumQuestion::findOrFail($id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return Response::apiError('Question not found', null, 404);
        }
        $cache_key = 'viewed_product_' . $user_id . '_' . $question->id;

        if (!Cache::has($cache_key)) {
            $question->increment('view_count');
            Cache::add($cache_key, 1, now()->addDays(1));
            return Response::apiSuccess('view incremented');
        }
        return Response::apiSuccess('already incremented');
    }
    public function question_answer($id)
    {
        $user = Auth::guard('api')->user();

        // Users I blocked
        $blockedByMe = UserBlocked::where('student_id', $user->id)
            ->pluck('blocked_id');

        // Users who blocked me
        $blockedMe = UserBlocked::where('blocked_id', $user->id)
            ->pluck('student_id');

        // Combine both directions
        $blockedUsers = $blockedByMe
            ->merge($blockedMe)
            ->unique()
            ->values()
            ->toArray();

        $question = ForumQuestion::with([
            'studentProfile',
            'answers' => function ($query) use ($blockedUsers) {
                $query->whereNotIn('user_id', $blockedUsers)
                    ->with('studentProfile')->where('is_deleted', '0');
            }
        ])
            ->whereNotIn('user_id', $blockedUsers)->where('deleted', '0')
            ->findOrFail($id);

        return response()->json([
            'message' => 'Question fetched successfully',
            'question' => new ReplyResource($question)
        ]);
    }
    /**
     * @OA\Post(
     *     path="/forum-report",
     *     tags={"Forum"},
     *     summary="Forum question answer report",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"forum_question_id", "forum_answer_id", "reason", "report_type"},
     *             @OA\Property(property="forum_question_id", type="integer", example=1),
     *             @OA\Property(property="forum_answer_id", type="integer", example=1),
     *             @OA\Property(property="reason", type="string", example="Spam"),
     *             @OA\Property(property="report_type", type="string", example="Question"),
     *         )
     *     ),
     *     @OA\Response(
     *     response=200,
     *     description="Report submitted successfully",
     *     @OA\JsonContent(
     *         type="object",
     *         @OA\Property(property="status", type="boolean", example=true),
     *         @OA\Property(property="data", type="string", nullable=true, example=null),
     *         @OA\Property(property="message", type="string", example="Report submitted successfully")
     *     )
     *     )
     * )
     */
    function reportForumQuestion(Request $request)
    {
        $request->validate([
            'forum_question_id' => 'required|exists:forum_questions,id',
            'forum_answer_id' => 'nullable|exists:forum_answers,id',
            'reason' => 'nullable|string',
            'report_type' => 'required|string',
        ]);
        $existingReport = ForumQuestionAnswerReport::where('forum_question_id', $request->forum_question_id)
            ->where('forum_answer_id', $request->forum_answer_id)
            ->where('student_id', Auth::id())
            ->first();
        if ($existingReport) {
            return Response::apiError('You have already reported this question/answer', null, 400);
        }
        $report = ForumQuestionAnswerReport::create([
            'forum_question_id' => $request->forum_question_id,
            'forum_answer_id' => $request->forum_answer_id,
            'reason' => $request->reason,
            'report_type' => $request->report_type,
            'student_id' => Auth::id(),
        ]);
        return Response::apiSuccess('Report submitted successfully');
    }
    /**
     * @OA\Post(
     *     path="/forum-answer-delete/{id}",
     *     tags={"Forum"},
     *     summary="Forum question answer delete",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="answer id",
     *         @OA\Schema(
     *             type="integer",
     *             example="1"
     *         )
     *     ),
     *     @OA\Response(
     *     response=200,
     *     description="Answer deleted successfully",
     *     @OA\JsonContent(
     *         type="object",
     *         @OA\Property(property="status", type="boolean", example=true),
     *         @OA\Property(property="data", type="string", nullable=true, example=null),
     *         @OA\Property(property="message", type="string", example="Answer deleted successfully")
     *     )
     *     )
     * )
     */
    function deleteAnswer(Request $request, $id)
    {
        $answer = ForumAnswer::findOrFail($id);
        if ($answer->user_id != Auth::id()) {
            return Response::apiError('Unauthorized', null, 403);
        }
        $answer->delete();
        return Response::apiSuccess('Answer deleted successfully');
    }

    /**
     * @OA\Delete(
     *     path="/student/deletemcq/{id}",
     *     summary="Delete an MCQ option",
     *     description="Deletes an MCQ option belonging to a question created by the authenticated student.",
     *     operationId="deleteMcq",
     *     tags={"Forum"},
     *     security={{"bearerAuth": {}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="MCQ ID",
     *         @OA\Schema(
     *             type="integer",
     *             example=1
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="MCQ deleted successfully",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="message",
     *                 type="string",
     *                 example="MCQ deleted successfully"
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="Unauthorized - Authentication required",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Unauthenticated.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Forbidden - MCQ does not belong to the authenticated student",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="Unauthorized")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=404,
     *         description="MCQ not found",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="message", type="string", example="No query results for model")
     *         )
     *     )
     * )
     */

    public function deletemcq($id)
    {
        $mcq = ForumQuestionMcq::findOrFail($id);

        if ($mcq->forum_question->user_id != Auth::id()) {
            return Response::apiError('Unauthorized', null, 403);
        }

        $mcq->delete();

        return Response::apiSuccess('MCQ deleted successfully');
    }
}
