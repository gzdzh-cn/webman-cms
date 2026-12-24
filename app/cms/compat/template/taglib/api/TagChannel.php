<?php
/**
 * 易优CMS
 * ============================================================================
 * 版权所有 2016-2028 海南赞赞网络科技有限公司，并保留所有权利。
 * 网站地址: http://www.eyoucms.com
 * ----------------------------------------------------------------------------
 * 如果商业用途务必到官方购买正版授权, 以免引起不必要的法律纠纷.
 * ============================================================================
 * Author: 小虎哥 <1105415366@qq.com>
 * Date: 2018-4-3
 */

namespace app\cms\compat\template\taglib\api;

final class TagChannel extends Base
{
    public $currentstyle = '';
    public $channelid = '';

    public function getChannel($typeid = '', $type = 'top', $currentstyle = '', $showalltext = 'off', $channelid = '', $notypeid = '')
    {
        $this->currentstyle = $currentstyle;
        $this->channelid = $channelid;
        return $this->getSwitchType($typeid ?: $this->tid,$type,$showalltext,$channelid,$notypeid);
    }

    public function getSwitchType($typeid = '', $type = 'top', $showalltext = 'off', $channelid = '', $notypeid = '')
    {
        $options = compact('typeid','type','showalltext','channelid','notypeid');
        return (new PublicCatalog())->channel($options + ['currentstyle'=>$this->currentstyle,'aid'=>$this->aid,'limit'=>100]);
    }

    public function getTree($typeid = '', $showAllTxt = 'off')
    {
        return (new PublicCatalog())->menuTree((int)$typeid,$showAllTxt);
    }

    public function getALL($type = '', $showAllTxt = 'off')
    {
        $menu = (new PublicCatalog())->menu([], $showAllTxt);
        unset($menu['branches']);
        return $menu[$type] ?? $menu;
    }

    public function getSon($typeid, $self = false, $showalltext = 'off')
    {
        return $this->getSwitchType($typeid,$self?'sonself':'son',$showalltext)['data'] ?: [];
    }

    public function getFirst($typeid)
    {
        return $this->getSwitchType($typeid,'first')['data'] ?: [];
    }

    public function getSelf($typeid, $showalltext = 'off')
    {
        return $this->getSwitchType($typeid,'self',$showalltext)['data'] ?: [];
    }

    public function getTop($notypeid = '')
    {
        return $this->getSwitchType($this->tid,'top','off',$this->channelid,$notypeid)['data'] ?: [];
    }

    public function getChannelTop($channelid, $showalltext = 'off', $notypeid = '')
    {
        return $this->getSwitchType(0,'channel',$showalltext,$channelid,$notypeid)['data'] ?: [];
    }

    public function getTopTypeid($typeid)
    {
        return (new PublicCatalog())->topId((int)$typeid);
    }
}
