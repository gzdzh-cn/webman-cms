<?php
declare(strict_types=1);
namespace app\cms\service;

use app\cms\repository\CmsRepository;
use InvalidArgumentException;

/** Durable receipts and a site-wide mutex. No provider credential is persisted here. */
final class BaiduPushCoordinator
{
    private LanguageStateStore $store;
    public function __construct(private CmsRepository $repository, private ?\Closure $clock = null)
    {
        $this->store = new LanguageStateStore('baidu-push', $repository);
    }
    private function now(): int { return $this->clock ? ($this->clock)() : time(); }
    private function day(): string { return (new \DateTimeImmutable('@'.$this->now()))->setTimezone(new \DateTimeZone('Asia/Shanghai'))->format('Y-m-d'); }
    public static function account(string $site, string $token): string { return hash('sha256', strtolower((string)parse_url($site, PHP_URL_HOST))."\0".$token); }
    private function atomic(callable $operation): mixed { return $this->repository->connection()->transaction($operation); }
    private function quota(string $account): array
    {
        $q = $this->store->read('account.'.$account);
        if (($q['day'] ?? '') !== $this->day()) $q = array_replace($q, ['day'=>$this->day(), 'remaining'=>null, 'checked_at'=>null]);
        return $q + ['remaining'=>null, 'checked_at'=>null, 'blocked_run'=>null];
    }
    public function receipt(string $id, string $lang): ?array
    {
        if (!preg_match('/^[a-f0-9]{24,64}$/D', $id)) throw new InvalidArgumentException('推送请求身份无效');
        $r = $this->store->read('run.'.$id);
        if (!$r) return null;
        if ($r['lang'] !== $lang) throw new InvalidArgumentException('推送请求身份与当前语言不符');
        return $this->present($r);
    }
    public function status(string $lang, ?string $account): array
    {
        // A normal execution is bounded by two 12s HTTP requests. An abandoned
        // sending marker is only reconciled while holding the same execution lock.
        $active = $this->store->read('active');
        if ($active && $this->now() - (int)$active['at'] > 90) $this->store->locked(fn() => $this->reconcile());
        $pointer = $this->store->read('language.'.$lang);
        $r = !empty($pointer['last_run']) ? $this->store->read('run.'.$pointer['last_run']) : [];
        $q = $account ? $this->quota($account) : ['remaining'=>null, 'checked_at'=>null, 'blocked_run'=>null];
        $blocked = $pointer['blocked_run'] ?? $q['blocked_run'] ?? null;
        $blockedReceipt = $blocked ? $this->store->read('run.'.$blocked) : [];
        return ['quota'=>['day'=>$this->day(), 'remaining'=>$q['remaining'], 'checked_at'=>$q['checked_at']],
            'receipt'=>$r ? $this->present($r) : null, 'blocked'=>(bool)$blocked,
            'blocked_run'=>$blockedReceipt && $blockedReceipt['lang'] === $lang ? $blocked : null,
            'blocked_message'=>$blocked ? '存在结果未知的提交，请先在百度核对，再由原任务所属语言确认恢复。' : null];
    }
    /** The caller already checked language permissions. Recovery never sends URLs. */
    public function acknowledge(string $lang, string $id): void
    {
        if (!preg_match('/^[a-f0-9]{24,64}$/D', $id)) throw new InvalidArgumentException('原推送任务身份无效');
        $this->store->locked(function () use ($lang, $id) {
            $this->reconcile();
            $r = $this->store->read('run.'.$id);
            $p = $this->store->read('language.'.$lang);
            if (!$r || $r['lang'] !== $lang || $r['status'] !== 'unknown' || ($p['blocked_run'] ?? null) !== $id || !empty($r['acknowledged_at'])) throw new InvalidArgumentException('原任务已变化或不需要恢复，请刷新记录后核对');
            $q = $this->quota($r['account']);
            if (($q['blocked_run'] ?? null) !== $id) throw new InvalidArgumentException('原任务的额度状态不一致，请先核对');
            $this->atomic(function () use ($id, $r, $p, $q) {
                $r['acknowledged_at'] = $this->now();
                $p['blocked_run'] = null;
                // The operator confirmed review, not a numerical quota. The next
                // new run probes one URL. This old run remains an immutable result.
                $q['blocked_run'] = null; $q['remaining'] = null; $q['checked_at'] = null;
                $this->store->write('run.'.$id, $r);
                $this->store->write('language.'.$r['lang'], $p);
                $this->store->write('account.'.$r['account'], $q);
            });
        });
    }
    public function execute(string $id, string $lang, string $account, string $site, array $selected, int $offset, int $limit, int $total, bool $scheduled, \Closure $send, ?\Closure $beforeSend): array
    {
        return $this->store->locked(function () use ($id,$lang,$account,$site,$selected,$offset,$limit,$total,$scheduled,$send,$beforeSend) {
            $this->reconcile();
            if ($existing = $this->receipt($id, $lang)) return $existing;
            $q = $this->quota($account); $p = $this->store->read('language.'.$lang);
            $r = ['request_id'=>$id,'lang'=>$lang,'account'=>$account,'site'=>$site,'source'=>$scheduled?'schedule':'manual',
                'at'=>$this->now(),'updated_at'=>$this->now(),'status'=>'running','stop_reason'=>'running','message'=>'正在分批提交',
                'limit'=>$limit,'selected'=>count($selected),'offset'=>$offset,'next_offset'=>$offset,'total'=>$total,
                'submitted'=>0,'confirmed'=>0,'accepted'=>0,'unaccepted'=>0,'unknown_count'=>0,'requests'=>0,
                'remaining'=>$q['remaining'],'quota_checked_at'=>$q['checked_at'],'not_same_site'=>[],'not_valid'=>[],
                'range_sha256'=>hash('sha256',json_encode($selected,JSON_THROW_ON_ERROR)),'batches'=>[],'pending'=>null];
            if (!empty($p['blocked_run']) || !empty($q['blocked_run'])) {
                $r['status']='blocked';$r['stop_reason']='unresolved';$r['message']='存在结果未知的提交，请先核对原任务并明确恢复';
                // Do not replace the pointer to the unresolved original receipt.
                $this->store->write('run.'.$id,$r);
                return $this->present($r);
            }
            $this->atomic(function () use ($r,$q,$p) {
                $this->store->write('run.'.$r['request_id'],$r);
                $this->store->write('account.'.$r['account'],$q);
                $this->store->write('language.'.$r['lang'],array_replace($p,['last_run'=>$r['request_id']]));
                $this->store->write('active',['id'=>$r['request_id'],'at'=>$this->now()]);
            });
            if ($q['remaining'] === 0) return $this->finish($r,$q,'skipped','quota_zero','百度明确返回的当日额度已用完，等待次日重新核验');
            for ($batch = 0; $batch < 2; $batch++) {
                if ($beforeSend && !$beforeSend()) return $this->finish($r,$q,$r['confirmed']?'partial':'cancelled','cancelled','自动推送已关闭，未发送的范围已取消');
                $count = $batch === 0 ? 1 : min($limit-$r['confirmed'],(int)$q['remaining'],count($selected)-$r['confirmed']);
                if ($count < 1) break;
                $urls = array_slice($selected,$r['confirmed'],$count);
                // Commit BEFORE network I/O. If persistence fails, no HTTP is sent.
                $r['pending']=['offset'=>$r['next_offset'],'count'=>$count,'urls'=>$urls,'at'=>$this->now()];
                $r['submitted']+=$count; $r['requests']++; $r['updated_at']=$this->now();
                $this->store->write('run.'.$id,$r);
                try { $outcome=$send($urls); }
                catch (\Throwable) { $outcome=['status'=>'unknown','reason'=>'transport','message'=>'连接失败或超时，提交结果未知，请先到百度平台核对']; }
                if ($outcome['status'] === 'unknown') {
                    $r['unknown_count']=$count;$q['remaining']=null;$q['checked_at']=null;$q['blocked_run']=$id;
                    return $this->finish($r,$q,'unknown',$outcome['reason'],$outcome['message']);
                }
                $r['pending']=null;
                $r['batches'][]=['submitted'=>$count,'status'=>$outcome['status'],'accepted'=>$outcome['accepted']??0,'remaining'=>$outcome['remaining']??null,'at'=>$this->now()];
                if ($outcome['status'] === 'rejected') {
                    // An over-quota error is not a measured remain=0.
                    $q['remaining']=$outcome['remaining']??null;$q['checked_at']=isset($outcome['remaining'])?$this->now():null;
                    return $this->finish($r,$q,$r['confirmed']?'partial':'failed',$outcome['reason'],$outcome['message']);
                }
                $r['confirmed']+=$count;$r['next_offset']=$offset+$r['confirmed'];
                $r['accepted']+=$outcome['accepted'];$r['unaccepted']+=$count-$outcome['accepted'];
                foreach (['not_same_site','not_valid'] as $key) $r[$key]=[...$r[$key],...$outcome[$key]];
                $q['day']=$this->day();$q['remaining']=$outcome['remaining'];$q['checked_at']=$this->now();
                // Preserve this batch even if the process dies before the next one.
                $this->persist($r,$q);
                if ($q['remaining']===0 || $r['confirmed']>=count($selected) || $r['confirmed']>=$limit) break;
            }
            $reason=$q['remaining']===0?'quota_zero':($r['confirmed']>=$limit?'limit':($r['confirmed']>=count($selected)?'range_complete':'request_limit'));
            $message=match($reason){'quota_zero'=>'百度明确返回当日剩余额度为 0，本次停止','limit'=>'已达到本次上限','request_limit'=>'已完成最多两批请求，未提交的范围保留至后续新任务',default=>'本次固定范围已提交完成'};
            return $this->finish($r,$q,($r['unaccepted']||$r['confirmed']<count($selected))?'partial':'success',$reason,$message);
        });
    }
    /** Called only under the execution mutex: an active marker means a dead owner. */
    private function reconcile(): void
    {
        $active=$this->store->read('active');
        if (!$active) return;
        $r=$this->store->read('run.'.$active['id']);
        if (!$r) throw new \RuntimeException('推送执行状态缺失，请先检查数据库');
        $q=$this->quota($r['account']);
        if ($r['status']==='running') {
            if ($r['pending']) {
                $r['unknown_count']=$r['pending']['count'];$q['blocked_run']=$r['request_id'];$q['remaining']=null;$q['checked_at']=null;
                $this->finish($r,$q,'unknown','interrupted','发送过程被中断，未确认范围不会自动重发，请到百度核对后恢复');
            } else $this->finish($r,$q,$r['confirmed']?'partial':'cancelled','interrupted','执行中断，已确认的回执已保留，尚未发送的范围未提交');
        } else $this->store->remove('active');
    }
    private function persist(array &$r,array $q): void
    {
        $r['remaining']=$q['remaining'];$r['quota_checked_at']=$q['checked_at'];$r['updated_at']=$this->now();
        $this->atomic(function () use ($r,$q) {
            $this->store->write('run.'.$r['request_id'],$r);
            $this->store->write('account.'.$r['account'],$q);
        });
    }
    private function finish(array $r,array $q,string $status,string $reason,string $message): array
    {
        $r['status']=$status;$r['stop_reason']=$reason;$r['message']=$message;
        $r['remaining']=$q['remaining'];$r['quota_checked_at']=$q['checked_at'];$r['updated_at']=$this->now();
        $this->atomic(function () use ($r,$q) {
            $this->store->write('run.'.$r['request_id'],$r);
            $this->store->write('account.'.$r['account'],$q);
            if ($r['status']==='unknown') {
                $p=$this->store->read('language.'.$r['lang']);$p['blocked_run']=$r['request_id'];
                $this->store->write('language.'.$r['lang'],$p);
            }
            $this->store->remove('active');
        });
        return $this->present($r);
    }
    private function present(array $r): array
    {
        // Do not return account fingerprints, URLs of uncertain batches, or raw responses.
        return array_intersect_key($r,array_flip(['request_id','lang','site','source','at','updated_at','status','stop_reason','message','limit','selected','offset','next_offset','total','submitted','confirmed','accepted','unaccepted','unknown_count','requests','remaining','quota_checked_at','not_same_site','not_valid','acknowledged_at']));
    }
}