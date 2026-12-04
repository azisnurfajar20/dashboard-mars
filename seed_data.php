<?php
require __DIR__ . '/vendor/autoload.php';
$app = Illuminate\Foundation\Application::configure(basePath: __DIR__)
    ->withRouting(function ($r) { $r->get('/_ping', fn () => 'ok'); })
    ->create();
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

$db = DB::connection()->getPdo();
$db->insert('INSERT INTO admission_periods (code, name, year, starts_on, ends_on, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
    ['2627', 'Penerimaan 2026/2027', 2026, '2026-09-01', '2027-08-31', 1, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$period = DB::table('admission_periods')->where('code', '2627')->value('id');

$progIds = [];
foreach (['S1-TEKNOLOGI-INFO','S1-SI','D4-AKUNTANSI','D3-MERCANTIL','PAUD','SD'] as $n) {
    $id = DB::table('programs')->insertGetId(['code'=>strtoupper($n),'name'=>$n,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
    $progIds[] = $id;
}
$schoolIds = [];
foreach (['SMA 1 YOGYAKARTA','SMA 2 YOGYAKARTA','SMP 1 YOGYAKARTA','SMP 2 YOGYAKARTA'] as $n) {
    $id = DB::table('schools')->insertGetId(['code'=>strtoupper($n),'name'=>$n,'city'=>'YOGYAKARTA','created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
    $schoolIds[] = $id;
}
$sourceIds = [];
foreach (['SOCIAL_MEDIA','LOWER','WORD_OF_MOUTH','SCHOOL_REFERRAL','EVENT'] as $n) {
    $id = DB::table('lead_sources')->insertGetId(['code'=>strtoupper($n),'name'=>$n,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
    $sourceIds[] = $id;
}

$names = ['Bayu Rachman','Citra Dewi Prasasti','Wildan Fauzan','Sari Komala Sari','Galuh Nugraha','Rizky Pratama','Aisyah Nurhaliza','Budi Santoso','Dewi Lestari','Fandi Made','Rina Wulandari','Guntur Widyatmoko'];
$priorities = ['hot','warm','hot','warm','cold','hot','warm','cold','warm','hot','cold','warm'];
$statuses = ['new_lead','contacted','joined_group','interested','considering','applied','interested','new_lead','contacted','joined_group','considering','applied'];
$leads = [];
for ($i = 0; $i < 12; $i++) {
    $daysAgo = 6 - ($i % 7);
    $created = date('Y-m-d H:00:00', strtotime("-$daysAgo days"));
    $leads[] = ['admission_period_id'=>$period,'program_id'=>$progIds[$i%count($progIds)],'school_id'=>$schoolIds[$i%count($schoolIds)],'lead_source_id'=>$sourceIds[$i%count($sourceIds)],'assigned_user_id'=>1,'full_name'=>$names[$i],'whatsapp'=>'0812'.$i,'email'=>strtolower($names[$i]).'@gmail.com','gender'=> ($i%2)?'L':'P','domicile'=>'YOGYAKARTA','graduation_year'=>2027,'status'=>$statuses[$i],'priority'=>$priorities[$i],'concerns'=>null,'marketing_notes'=>'Demo data for Metis dashboard verification.','last_contact_at'=>$created,'next_action'=>'Follow-up via WhatsApp','next_follow_up_at'=>date('Y-m-d H:i:s'),'do_not_contact_at'=>null,'created_at'=>$created,'updated_at'=>date('Y-m-d H:i:s')];
}
DB::table('leads')->insert($leads);

$titles = ['Follow up lead #1','Hubungi Sari','Kirim informasi akademik','Jadwalkan ujian','Balas WhatsApp #4'];
for ($i=0;$i<8;$i++){
    $due = date('Y-m-d H:i:s', strtotime("-{$i} days"));
    DB::table('tasks')->insert(['lead_id'=>($i%12)+1,'assigned_user_id'=>1,'title'=>$titles[$i%5],'category'=>'contact','priority'=> ($i<2?'urgent':($i<4?'high':'normal')),'status'=>'open','due_at'=>$due,'completed_at'=>null,'notes'=>'demo','created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
}
$activities = [];
for ($i=0;$i<8;$i++){
    $leadId = ($i%12)+1;
    $occurred = date('Y-m-d H:i:s', strtotime("-$i days"));
    $activities[] = ['lead_id'=>$leadId,'actor_id'=>1,'type'=>($i%3===0?'lead_created':($i%3===1?'contact_opted_in':'lead_contacted')),'channel'=>'wa','notes'=>'demo','occurred_at'=>$occurred,'created_at'=>$occurred,'updated_at'=>$occurred];
}
DB::table('lead_activities')->insert($activities);

echo "Seeded: period=$period, programs=".count($progIds).", schools=".count($schoolIds).", sources=".count($sourceIds).", leads=".count($leads)." tasks=8 activities=8\n";
