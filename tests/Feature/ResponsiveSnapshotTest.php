<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Outil de contrôle visuel, pas un vrai test : enregistre le HTML des pages de chaque espace, avec
 * un script qui mesure les débordements horizontaux à largeur téléphone. Il ne tourne que si la
 * variable d'environnement SNAPSHOT_DIR désigne le dossier de sortie ; sinon il est ignoré.
 */
class ResponsiveSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private const DETECT = <<<'HTML'
<script>
window.addEventListener('load', function () { setTimeout(function () {
  var W = window.innerWidth, out = [];
  function scrolls(el) { for (var p = el.parentElement; p && p !== document.body; p = p.parentElement) { var o = getComputedStyle(p).overflowX; if (o === 'auto' || o === 'scroll') return true; } return false; }
  function hiddenUp(el) { for (var p = el; p && p !== document.body; p = p.parentElement) { var cs = getComputedStyle(p); if (cs.display === 'none' || cs.visibility === 'hidden' || cs.position === 'fixed') return true; } return false; }
  document.querySelectorAll('body *').forEach(function (el) {
    if (['SCRIPT','STYLE','OPTION','DATALIST','TEMPLATE','svg','path'].indexOf(el.tagName) >= 0) return;
    var r = el.getBoundingClientRect();
    if (r.width === 0 || r.right <= W + 1) return;
    if (scrolls(el) || hiddenUp(el)) return;
    var p = el.parentElement, pr = p ? p.getBoundingClientRect() : null;
    if (pr && pr.right > W + 1 && !scrolls(p) && !hiddenUp(p)) return; // garde seulement le plus haut fautif... sauf si le parent ne déborde pas
    out.push(el.tagName.toLowerCase() + '.' + String(el.className && el.className.baseVal === undefined ? el.className : '').trim().split(/\s+/).slice(0, 8).join('.') + ' [w=' + Math.round(r.width) + ' right=' + Math.round(r.right) + '] ' + (el.innerText || '').trim().replace(/\s+/g, ' ').slice(0, 60));
  });
  var pre = document.createElement('pre'); pre.id = '__overflow'; pre.textContent = JSON.stringify({w: W, sw: document.documentElement.scrollWidth, items: out.slice(0, 15)});
  document.body.appendChild(pre);
}, 2500); });
</script>
HTML;

    public function test_snapshot(): void
    {
        $dir = getenv('SNAPSHOT_DIR');
        if (! $dir) {
            $this->markTestSkipped('Définir SNAPSHOT_DIR pour générer les captures HTML.');
        }
        @mkdir($dir, 0777, true);

        Carbon::setTestNow('2026-12-05 10:00:00');
        DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn ($d, $f) => $d ? date(strtr($f, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd']), strtotime($d)) : null, 2);
        $school = School::create(['name' => 'Groupe Scolaire Les Étoiles de Cocody', 'slug' => 'etoiles', 'status' => 'active', 'structures' => ['creche', 'maternelle', 'primaire']]);
        $year = SchoolYear::create(['school_id' => $school->id, 'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-01', 'is_active' => true]);
        $cp1 = SchoolClass::create(['school_id' => $school->id, 'name' => 'CP1 A', 'level' => 'CP1', 'cycle' => 'primaire', 'total_tuition' => 150000, 'registration_fee' => 25000]);
        $creche = SchoolClass::create(['school_id' => $school->id, 'name' => 'Bébés', 'level' => 'Bébés (0-1 an)', 'cycle' => 'creche', 'total_tuition' => 300000, 'registration_fee' => 50000]);

        $mk = function (string $role, ?int $schoolId) {
            $u = new User(['first_name' => 'Aminata', 'last_name' => 'Kouassi-Bamba', 'email' => "$role@resp.test", 'password' => bcrypt('x'), 'phone' => '0707070707']);
            $u->role = $role;
            $u->school_id = $schoolId;
            $u->save();

            return $u;
        };
        $roles = ['school_admin', 'accountant', 'secretary', 'care_manager', 'care_staff', 'reception', 'canteen_manager', 'teacher', 'parent', 'super_admin'];
        $users = [];
        foreach ($roles as $role) {
            $users[$role] = $mk($role, $role === 'super_admin' ? null : $school->id);
        }
        TeacherAssignment::create(['school_id' => $school->id, 'school_class_id' => $cp1->id, 'user_id' => $users['teacher']->id, 'school_year_id' => $year->id, 'is_main_teacher' => true]);
        DB::table('care_staff_assignments')->insert(['school_id' => $school->id, 'user_id' => $users['care_staff']->id, 'school_class_id' => $creche->id, 'created_at' => now(), 'updated_at' => now()]);

        $session = new CashSession(['opening_float' => 10000]);
        $session->school_id = $school->id;
        $session->opened_by = $users['school_admin']->id;
        $session->opened_at = now();
        $session->save();

        foreach ([[$cp1, 'Jean-Baptiste Emmanuel'], [$cp1, 'Fatoumata'], [$creche, 'Adjoua']] as $i => [$class, $first]) {
            $s = new Student(['first_name' => $first, 'last_name' => 'Kouassi-Bamba', 'birth_date' => $class === $creche ? '2025-06-01' : '2019-01-01', 'gender' => 'M', 'status' => 'active', 'guardian_name' => 'Aminata Kouassi-Bamba', 'guardian_phone' => '0707070707', 'guardian_email' => 'parent@resp.test']);
            $s->school_id = $school->id;
            $s->save();
            $s->classes()->attach($class->id);
            DB::table('parent_student')->insert(['parent_id' => $users['parent']->id, 'student_id' => $s->id, 'school_id' => $school->id]);
            $e = Enrollment::create(['student_id' => $s->id, 'school_id' => $school->id, 'school_year_id' => $year->id, 'school_class_id' => $class->id, 'status' => 'enrolled', 'enrollment_date' => '2026-09-01']);
            StudentInstallment::generateScheduleFor($e, $class, '2026-09-01');
            $inst = StudentInstallment::where('enrollment_id', $e->id)->first();
            Payment::create(['school_id' => $school->id, 'enrollment_id' => $e->id, 'student_installment_id' => $inst->id, 'amount' => 15000, 'payment_date' => '2026-09-02', 'payment_method' => 'cash', 'payment_type' => $inst->type, 'received_by' => $users['school_admin']->id, 'cash_session_id' => $session->id]);
        }

        $index = [];
        foreach ($users as $role => $user) {
            $this->actingAs($user);
            $start = match ($role) {
                'parent' => ['/parent'], 'teacher' => ['/teacher'], 'super_admin' => ['/superadmin/dashboard'],
                'care_manager', 'care_staff', 'reception', 'canteen_manager' => array_values(array_map(fn ($r) => parse_url(route($r), PHP_URL_PATH), array_filter(Permissions::HOME_ROUTES, fn ($r, $p) => $user->hasPermission($p), ARRAY_FILTER_USE_BOTH))),
                default => ['/app', '/app/students/1', '/app/students/1/dossier', '/app/enrollments/1', '/app/payments/create', '/app/creche'],
            };
            $queue = array_map(fn ($u) => $u, $start);
            $seen = [];
            $n = 0;
            while ($queue && $n < 140) {
                $url = array_shift($queue);
                $key = preg_replace('/\d+/', 'N', parse_url($url, PHP_URL_PATH));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                try {
                    $res = $this->get($url);
                } catch (\Throwable) {
                    continue;
                }
                if ($res->isRedirect() && ($loc = $res->headers->get('Location'))) {
                    $p = parse_url($loc, PHP_URL_PATH);
                    if ($p) { unset($seen[preg_replace('/d+/', 'N', $p)]); $queue[] = $p.(($q = parse_url($loc, PHP_URL_QUERY)) ? "?$q" : ''); }
                    continue;
                }
                if ($res->getStatusCode() !== 200 || ! str_contains((string) $res->headers->get('Content-Type'), 'html')) {
                    continue;
                }
                $html = (string) $res->getContent();
                if (! str_contains($html, '</body>')) {
                    continue;
                }
                $n++;
                $file = $role.'__'.trim(preg_replace('/[^a-z0-9]+/i', '_', $key), '_').'.html';
                file_put_contents($dir.'/'.$file, str_replace('</body>', self::DETECT.'</body>', $html));
                $index[] = $file."\t".$url;

                preg_match_all('/href="([^"#]+)"/', $html, $m);
                foreach ($m[1] as $href) {
                    $href = html_entity_decode($href);
                    $path = parse_url($href, PHP_URL_PATH) ?? '';
                    $q = parse_url($href, PHP_URL_QUERY);
                    if (! preg_match('#^/(app|extras|canteen|gouter|teacher|parent|profile|superadmin)#', $path)) {
                        continue;
                    }
                    if (preg_match('#logout|export|pdf|download|excel|/sw$|receipt|card|photo|file|image|qr|offline#i', $path)) {
                        continue;
                    }
                    $queue[] = $path.($q ? "?$q" : '');
                }
            }
        }
        file_put_contents($dir.'/_index.txt', implode("\n", $index));
        $this->assertTrue(true);
    }
}
