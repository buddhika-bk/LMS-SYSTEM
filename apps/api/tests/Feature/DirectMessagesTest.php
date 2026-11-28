<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DirectMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_student_and_teacher_message_with_private_attachment_and_unread_counts(): void
    {
        Storage::fake('local');
        $student = $this->demo('student');
        $teacher = $this->demo('teacher');
        $this->getJson('/api/v1/messages/contacts')->assertUnauthorized();
        $this->actingAs($student)->getJson('/api/v1/messages/contacts')
            ->assertOk()->assertJsonCount(1, 'contacts')->assertJsonPath('contacts.0.id', $teacher->id);
        $this->postJson("/api/v1/messages/contacts/$teacher->id/thread", [])->assertUnprocessable();
        $result = $this->post("/api/v1/messages/contacts/$teacher->id/thread", [
            'body' => 'Could you review my working?',
            'file' => UploadedFile::fake()->createWithContent('working.txt', "1/4 + 2/4 = 3/4\n"),
        ], ['Accept' => 'application/json'])->assertCreated();
        $file = $result->assertJsonPath('attachment.name', 'working.txt')->json('attachment.url');
        $message = $result->json('id');
        $this->get($file)->assertDownload('working.txt')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->demo('parent'))->getJson($file)->assertForbidden();
        $this->actingAs(User::where('email', 'kavindu@demo.mathpath.lk')->sole())->getJson($file)->assertNotFound();
        $this->actingAs($teacher)->getJson('/api/v1/messages/contacts')->assertOk()
            ->assertJsonPath('contacts.0.id', $student->id)->assertJsonPath('contacts.0.unreadCount', 1);
        $this->get($file)->assertDownload('working.txt');
        $this->getJson("/api/v1/messages/contacts/$student->id/thread")
            ->assertOk()->assertJsonPath('messages.0.body', 'Could you review my working?');
        $this->patchJson("/api/v1/messages/contacts/$student->id/read", ['through' => $message])->assertOk();
        $this->getJson('/api/v1/messages/contacts')->assertOk()->assertJsonPath('contacts.0.unreadCount', 0);
        $this->postJson("/api/v1/messages/contacts/$student->id/thread", ['body' => 'Yes, good work.'])->assertCreated();
        $this->actingAs($student)->getJson("/api/v1/messages/contacts/$teacher->id/thread?after=$message")
            ->assertOk()->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.body', 'Yes, good work.');
    }

    public function test_revoked_class_membership_blocks_chat_and_attachments(): void
    {
        Storage::fake('local');
        $student = $this->demo('student');
        $teacher = $this->demo('teacher');
        $otherInstitution = DB::table('institutions')->insertGetId(['name' => 'Other school']);
        $outsider = User::factory()->create(['institution_id' => $otherInstitution, 'role' => 'teacher']);
        $this->actingAs($student)->postJson("/api/v1/messages/contacts/$outsider->id/thread", ['body' => 'Message'])
            ->assertNotFound();
        $file = $this->post("/api/v1/messages/contacts/$teacher->id/thread", [
            'file' => UploadedFile::fake()->createWithContent('worksheet.pdf', "%PDF-1.4\n%%EOF"),
        ], ['Accept' => 'application/json'])->assertCreated()->json('attachment.url');

        DB::table('class_members')->where('user_id', $student->id)->delete();
        $this->actingAs($teacher)->getJson("/api/v1/messages/contacts/$student->id/thread")->assertNotFound();
        $this->getJson($file)->assertNotFound();
        $this->actingAs($student)->getJson('/api/v1/messages/contacts')->assertOk()->assertJsonCount(0, 'contacts');
        $this->getJson($file)->assertNotFound();
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
