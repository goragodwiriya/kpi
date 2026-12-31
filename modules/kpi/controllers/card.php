<?php
/**
 * @filesource modules/kpi/controllers/card.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Card;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;

/**
 * ใบ KPI ของหน่วยงานหรือคน: ดูคะแนน ส่งเป้า เห็นชอบ ตีกลับ
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/card/get?cycle=&owner=m1|u2
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            list($unitId, $memberId) = Item::parseOwner(self::line($request->get('owner'), 12) ?: 'm'.(int) $login->id);
            if (!$cycle || ($memberId > 0 ? !Access::canSeeMember($login, $memberId) : (!Org::unit($unitId) || !Access::canSeeUnit($login, $unitId)))) {
                return $this->missing();
            }
            $board = Board::load($cycle, $memberId > 0 ? [['member_id', $memberId]] : [['member_id', 0], ['unit_id', $unitId]]);
            $key = Item::ownerKey($unitId, $memberId);
            $owner = $board->owners[$key] ?? null;
            $card = $owner ? $owner->items : [];
            $reviewer = Org::cardReviewer($unitId, $memberId);
            $who = $memberId > 0 ? $memberId : Org::head($unitId);
            $open = $cycle->status === Cycle::OPEN || $cycle->status === Cycle::SETUP;
            $state = Item::cardState($card);
            $edit = $open && Access::canWrite($login) && Access::canEditCard($login, $unitId, $memberId);
            $approve = $open && Access::canWrite($login) && self::canApprove($login, $reviewer, $who);
            $blocker = Item::blocker($card);
            $sum = Item::weightSum($card);
            $notes = array_values(array_unique(array_filter(array_map(function ($item) {
                return $item->note;
            }, $card), 'strlen')));
            return $this->page([
                'cycle_id' => (string) $cycle->id,
                'cycle_name' => $cycle->name,
                'owner' => $key,
                'name' => Item::ownerName($unitId, $memberId),
                'is_unit' => $memberId === 0,
                'unit_name' => $memberId > 0 ? Org::unitName($unitId) : '',
                'reviewer_name' => $reviewer > 0 ? Org::name($reviewer) : Language::get('KPI administrator'),
                'items' => array_values(array_map([Board::class, 'toArray'], $card)),
                'score' => $owner ? $owner->score : null,
                'tone' => $owner ? $owner->tone : 'none',
                'width' => $owner && $owner->score !== null ? min(100, (int) round($owner->score)) : 0,
                'coverage' => $owner ? $owner->coverage : 0,
                'weight_sum' => $sum,
                'weight_ok' => $sum === 100.0,
                'state' => $state,
                'pending' => $state === 'pending',
                'notes' => $state === 'returned' ? $notes : [],
                'advice' => $edit ? Item::advice($card) : [],
                'blocker' => $card && ($state === 'draft' || $state === 'returned') ? $blocker : '',
                'can_edit' => $edit,
                'can_spread' => $edit && count($card) > 0 && $sum !== 100.0,
                'can_submit' => $edit && !$approve && $blocker === '' && ($state === 'draft' || $state === 'returned'),
                'can_use' => $approve && $edit && $blocker === '' && ($state === 'draft' || $state === 'returned'),
                'can_approve' => $approve && $state === 'pending',
                'new_url' => '/kpi-edit?cycle='.$cycle->id.'&owner='.$key,
                'result_url' => $memberId > 0 ? '/kpi-result?cycle='.$cycle->id.'&member='.$memberId : ''
            ], ['cycle' => Cycle::options()]);
        });
    }

    /**
     * ผู้ดูแลเห็นชอบแทนได้ทุกใบที่ไม่ใช่ของตัวเอง
     *
     * @param object $login
     * @param int    $reviewer
     * @param int    $who
     *
     * @return bool
     */
    protected static function canApprove($login, $reviewer, $who)
    {
        return Access::isReviewer($login, $reviewer, $who) || (Access::canManage($login) && (int) $login->id !== (int) $who);
    }

    /**
     * ตรวจคำขอที่ทำกับทั้งใบ
     *
     * @param Request  $request
     * @param callable $callback fn($login, $cycle, $card, $unitId, $memberId, $reviewer, $who)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onCard(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            $cycle = $this->cycle($request);
            list($unitId, $memberId) = Item::parseOwner(self::line($request->post('owner'), 12));
            if (!$cycle || ($memberId > 0 ? !Access::canSeeMember($login, $memberId) : !Org::unit($unitId))) {
                return $this->missing();
            }
            if ($cycle->status >= Cycle::CLOSED) {
                return $this->errorResponse(Language::get('This cycle is closed'), 400);
            }
            $who = $memberId > 0 ? $memberId : Org::head($unitId);
            return $callback($login, $cycle, Item::card($cycle->id, $unitId, $memberId), $unitId, $memberId, Org::cardReviewer($unitId, $memberId), $who);
        });
    }

    /**
     * POST api/kpi/card/spread แบ่งน้ำหนักให้ครบ 100
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function spread(Request $request)
    {
        return $this->onCard($request, function ($login, $cycle, $card, $unitId, $memberId) {
            if (!Access::canEditCard($login, $unitId, $memberId)) {
                return $this->denied();
            }
            Item::atomic(function () use ($card, $login) {
                Item::spread($card, $login->id);
            });
            return $this->done();
        });
    }

    /**
     * POST api/kpi/card/submit ส่งให้ผู้เห็นชอบ — ผู้เห็นชอบเป็นคนตั้งเองใช้ได้ทันที
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function submit(Request $request)
    {
        return $this->onCard($request, function ($login, $cycle, $card, $unitId, $memberId, $reviewer, $who) {
            if (!Access::canEditCard($login, $unitId, $memberId)) {
                return $this->denied();
            }
            $blocker = Item::blocker($card);
            if ($blocker !== '') {
                return $this->errorResponse($blocker, 400);
            }
            $url = '/kpi-card?cycle='.$cycle->id.'&owner='.Item::ownerKey($unitId, $memberId);
            $name = Item::ownerName($unitId, $memberId);
            if (self::canApprove($login, $reviewer, $who)) {
                Item::approve($card, $login->id);
                Notify::send($who, Language::get('Your KPI targets are in use'), $name.' · '.$cycle->name, $url, $login->id);
                return $this->done('The targets are in use now');
            }
            Item::submit($card, $login->id);
            Notify::send(Org::notifyFor($reviewer), Language::get('KPI targets are waiting for your approval'), $name.' · '.$cycle->name, $url, $login->id);
            return $this->done('Sent for approval');
        });
    }

    /**
     * POST api/kpi/card/approve
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function approve(Request $request)
    {
        return $this->onCard($request, function ($login, $cycle, $card, $unitId, $memberId, $reviewer, $who) {
            if (!self::canApprove($login, $reviewer, $who)) {
                return $this->denied();
            }
            if (Item::cardState($card) !== 'pending') {
                return $this->errorResponse(Language::get('Nothing is waiting for approval'), 400);
            }
            $blocker = Item::blocker($card);
            if ($blocker !== '') {
                return $this->errorResponse($blocker, 400);
            }
            Item::approve($card, $login->id);
            Notify::send($who, Language::get('Your KPI targets were approved'), Item::ownerName($unitId, $memberId).' · '.$cycle->name, '/kpi-card?cycle='.$cycle->id.'&owner='.Item::ownerKey($unitId, $memberId), $login->id);
            return $this->done('Approved');
        });
    }

    /**
     * GET api/kpi/card/reason เปิดหน้าต่างใส่เหตุผลที่ตีกลับ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function reason(Request $request)
    {
        return $this->read($request, function () use ($request) {
            return $this->modal('return-card', '{LNG_Return the targets}', ['cycle' => self::int($request->get('cycle')), 'owner' => self::line($request->get('owner'), 12)]);
        });
    }

    /**
     * POST api/kpi/card/giveback
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function giveback(Request $request)
    {
        return $this->onCard($request, function ($login, $cycle, $card, $unitId, $memberId, $reviewer, $who) use ($request) {
            if (!self::canApprove($login, $reviewer, $who)) {
                return $this->denied();
            }
            $reason = self::line($request->post('reason'), 500);
            if ($reason === '') {
                return $this->formErrorResponse(['reason' => Language::get('Please fill in')], 400);
            }
            if (Item::cardState($card) !== 'pending') {
                return $this->errorResponse(Language::get('Nothing is waiting for approval'), 400);
            }
            Item::giveBack($card, $login->id, $reason);
            Notify::send($who, Language::get('Your KPI targets were returned'), $reason, '/kpi-card?cycle='.$cycle->id.'&owner='.Item::ownerKey($unitId, $memberId), $login->id);
            return $this->done('Returned');
        });
    }
}
