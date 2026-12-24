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

final class TagType extends Base
{
    public function getSelf($typeid, $addfields = '')
    {
        return $this->getType($typeid,'self',$addfields)['data'] ?: [];
    }

    public function getTop($typeid)
    {
        return $this->getType($typeid,'top')['data'] ?: [];
    }

    public function getType($typeid = '', $type = 'self', $addfields = '', $infolen = '',$suffix = true)
    {
        $options = [];
        $options += array_filter(compact('typeid','type','addfields','infolen','suffix'), static fn($v) => $v !== '' && $v !== null);
        return (new PublicTags())->read('apiType', $options + ['aid'=>$this->aid, 'typeid'=>$this->tid]);
    }
}
