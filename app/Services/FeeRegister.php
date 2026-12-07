<?php
namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class FeeRegister
{
    public const HEADERS = [
        'students'=>['student_id','full_name','class_section','parent_name','parent_phone'],
        'families'=>['student_id','parent_email'],
        'fees'=>['invoice_id','student_id','fee_period','amount_due','due_date','status'],
        'bank'=>['date','utr','credit','narration'],
    ];

    public static function phone(string $phone): string
    {
        return preg_replace('/[+\s()-]/','',$phone);
    }

    private function validate(array $row, array $rules): void
    {
        $v = Validator::make($row,$rules);
        if ($v->fails()) {
            throw new DomainException($v->errors()->first());
        }
    }

    public function student(array $r): void
    {
        $r['parent_phone'] = self::phone($r['parent_phone']);
        $this->validate($r, ['student_id'=>['required','regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,29}\z/'],
            'full_name'=>'required|string|max:100','class_section'=>'required|string|max:20',
            'parent_name'=>'nullable|string|max:100','parent_phone'=>['required','regex:/\A\d{8,15}\z/']]);
        DB::table('students')->upsert([array_merge($r,['created_at'=>now(),'updated_at'=>now()])],['student_id'],
            ['full_name','class_section','parent_name','parent_phone','updated_at']);
    }

    public function family(array $r): void
    {
        $email=strtolower($r['parent_email']);
        $this->validate($r,['parent_email'=>'required|email|max:254','student_id'=>'required|string|max:30']);
        $this->lockStudent($r['student_id']);
        $user=User::where('email',$email)->lockForUpdate()->first();
        if (!$user) {
            $user=new User();
            $user->forceFill(['name'=>'Parent','email'=>$email,'feesync_role'=>'parent','password'=>Hash::make(Str::random(48))])->save();
        }
        if ($user->feesync_role !== 'parent') {
            throw new DomainException('The email belongs to a staff account.');
        }
        DB::table('feesync_guardians')->updateOrInsert(['student_id'=>$r['student_id'],'user_id'=>$user->id]);
    }

    private function lockStudent(string $id): void
    {
        if (!DB::table('students')->where('student_id',$id)->lockForUpdate()->first()) {
            throw new DomainException('Student ID is missing from the student register.');
        }
    }

    public function fee(array $r): void
    {
        $this->validate($r,['student_id'=>'required|string|max:30','fee_period'=>'required|string|max:50','due_date'=>'required|date_format:Y-m-d',
            'amount_due'=>['required','regex:/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/','numeric','gt:0'],
            'invoice_id'=>'nullable|integer|min:1']);
        $this->lockStudent($r['student_id']);
        $match=DB::table('fee_invoices')->where('student_id',$r['student_id']);
        if ($r['invoice_id'] !== '') {
            $match->where('invoice_id',$r['invoice_id']);
        } else {
            $match->where('fee_period',$r['fee_period']);
        }
        $rows=$match->lockForUpdate()->get();
        if ($rows->count()>1 || ($r['invoice_id']!=='' && $rows->isEmpty())) {
            throw new DomainException('Check invoice ID and student. Use an existing invoice ID for ambiguous periods.');
        }
        $invoice=$rows->first();
        if ($r['status']!=='' && $r['status']!==($invoice->status ?? 'Pending')) {
            throw new DomainException('Payment status is set when a school administrator confirms receipt.');
        }
        $data=['fee_period'=>$r['fee_period'],'amount_due'=>$r['amount_due'],'due_date'=>$r['due_date']];
        if (!$invoice) {
            DB::table('fee_invoices')->insert($data+['student_id'=>$r['student_id'],'status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
        } elseif ($invoice->fee_period!==$r['fee_period'] || (float)$invoice->amount_due!==(float)$r['amount_due'] || $invoice->due_date!==$r['due_date']) {
            if ($invoice->status!=='Pending' || DB::table('parent_claims')->where('invoice_id',$invoice->invoice_id)->exists()) {
                throw new DomainException('An invoice with payment activity cannot be edited by import.');
            }
            DB::table('fee_invoices')->where('invoice_id',$invoice->invoice_id)->update($data+['updated_at'=>now()]);
        }
    }

    public function rows(string $kind)
    {
        return match ($kind) {
            'students'=>DB::table('students')->select(self::HEADERS[$kind])->orderBy('student_id'),
            'fees'=>DB::table('fee_invoices')->select(self::HEADERS[$kind])->orderBy('invoice_id'),
            'families'=>DB::table('feesync_guardians as g')->join('users as u','u.id','=','g.user_id')
                ->where('u.feesync_role','parent')->select('g.student_id','u.email as parent_email')->orderBy('g.student_id')->orderBy('u.id'),
            'bank'=>DB::table('bank_statements')->select('txn_date as date','utr_number as utr','credit_amount as credit','narration')->orderBy('bank_txn_id'),
        };
    }
}
