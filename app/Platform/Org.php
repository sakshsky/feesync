<?php

namespace App\Platform;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Org
{
    public const PRESETS = [
        'school'=>['Student','Parent','Fee','one_time'],
        'society'=>['Flat','Resident','Maintenance','monthly'],
        'coaching'=>['Learner','Guardian','Tuition','monthly'],
        'gym'=>['Member','Member','Dues','monthly'],
        'clinic'=>['Patient','Payer','Bill','one_time'],
        'custom'=>['Unit','Payer','Charge','one_time'],
    ];
    public readonly int $id;
    public function __construct(public object $org, public string $role, public ?int $userId=null,
        public ?int $payerId=null, public ?int $supportId=null)
    {
        $this->id=$org->id;
    }

    public static function create(string $name,string $type,bool $demo=false): int
    {
        [$unit,$payer,$charge,$cycle]=self::PRESETS[$type];
        return DB::table('organizations')->insertGetId(['name'=>$name,'type'=>$type,
            'slug'=>strtolower(\Illuminate\Support\Str::random(18)), 'is_demo'=>$demo,
            'settings_json'=>json_encode(compact('cycle')), 'terminology_json'=>json_encode(compact('unit','payer','charge')),
            'channels_json'=>json_encode(['portal'=>true,'whatsapp'=>false,'email'=>false]),
            'compliance_json'=>json_encode(['retention_days'=>365,'version'=>1,'consent_text'=>'I agree to receive payment reminders and receipts by WhatsApp. Reply STOP to opt out.','deletion_policy'=>'retain']),
            'created_at'=>now(),'updated_at'=>now()]);
    }

    public static function system(int $orgId): self
    {
        return new self(DB::table('organizations')->where('id',$orgId)->firstOrFail(),'system');
    }

    public static function owner(int $orgId): self
    {
        return new self(DB::table('organizations')->where('id',$orgId)->firstOrFail(),'super_admin',auth()->id());
    }

    public function label(string $key): string
    {
        return $this->options('terminology')[$key] ?? ucfirst($key);
    }

    public function options(string $key): array
    {
        return json_decode($this->org->{$key.'_json'} ?? '{}',true) ?: [];
    }

    public function allow(string ...$roles): void
    {
        abort_unless(in_array($this->role,$roles,true),403);
    }

    public function table(string $name): Builder
    {
        return DB::table($name)->where($name.'.org_id',$this->id);
    }

    public function audit(string $action,string $entity,int|string|null $id,mixed $before=null,mixed $after=null): void
    {
        self::record($this->id,$this->supportId?'super_admin':$this->role,$this->supportId??$this->userId,
            $action,$entity,$id,$before,$after);
    }

    public static function record(?int $org,string $actor,?int $user,string $action,string $entity,int|string|null $id,mixed $before=null,mixed $after=null): void
    {
        DB::table('audit_logs')->insert(['org_id'=>$org,'actor_type'=>$actor,'actor_id'=>$user,'action'=>$action,
            'entity_type'=>$entity,'entity_id'=>$id,'before_json'=>json_encode($before,JSON_THROW_ON_ERROR),
            'after_json'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }

    public function notify(string $event,string $message,?int $payerId=null): void
    {
        $email=!$this->org->is_demo && ($this->options('channels')['email']??false);
        $this->table('alerts')->insert(['org_id'=>$this->id,'payer_id'=>$payerId,'event'=>$event,'message'=>$message,
            'mail_state'=>$email?'pending':'off','created_at'=>now()]);
    }

    public function consent(int $payerId,bool $optIn,string $source): void
    {
        DB::transaction(function() use($payerId,$optIn,$source) {
            $q=$this->table('payers')->where('id',$payerId);
            $p=(clone $q)->lockForUpdate()->firstOrFail();
            if ($optIn && $p->opt_out_at && \Carbon\Carbon::parse($p->opt_out_at)->tz('Asia/Kolkata')->isSameMonth(now('Asia/Kolkata'))) {
                throw ValidationException::withMessages(['consent'=>'Opt-out is locked for this cycle.']);
            }
            if ((bool)$p->whatsapp_opt_in===$optIn && ($optIn || $p->opt_out_at)) return;
            $q->update(['whatsapp_opt_in'=>$optIn,'opt_out_at'=>$optIn?null:now(),
                'consent_given_at'=>$optIn?now():$p->consent_given_at,'updated_at'=>now()]);
            $policy=$this->options('compliance');
            $this->table('consent_records')->insert(['org_id'=>$this->id,'payer_id'=>$payerId,'opt_in'=>$optIn,
                'source'=>$source,'version'=>$policy['version']??1,'consent_text'=>$policy['consent_text']??'','created_at'=>now()]);
            $this->audit('consent.changed','payer',$payerId,(bool)$p->whatsapp_opt_in,$optIn);
        });
    }
}
