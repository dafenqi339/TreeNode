<?php
/**
 * 树节点状态枚举
 * Class TreeNodeStatusEnum
 * @package app\common\enum
 */
class TreeNodeStatusEnum
{
    /**
     * 节点状态
     */
    const PENDING = 0;      // 待确认
    const CONFIRMED = 1;    // 已确认
    const INVALID = 2;      // 已失效
    
    /**
     * @notes 获取状态描述
     * @param int $status
     * @return string
     * @author Tab
     * @date 2025/12/16
     */
    public static function getStatusDesc($status)
    {
        $desc = [
            self::PENDING => '待确认',
            self::CONFIRMED => '已确认',
            self::INVALID => '已失效',
        ];
        return $desc[$status] ?? '未知';
    }
    
    /**
     * @notes 获取所有状态
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getAllStatus()
    {
        return [
            self::PENDING => '待确认',
            self::CONFIRMED => '已确认',
            self::INVALID => '已失效',
        ];
    }
}
