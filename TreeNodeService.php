
use app\common\enum\TreeNodeStatusEnum;
use app\common\enum\TreeNodeTypeEnum;
use app\common\model\TreeNode;
use app\common\model\User;
use think\facade\Db;

/**
 * 树节点服务
 * Class TreeNodeService
 * @package app\common\service
 */
class TreeNodeService
{
    /**
     * @notes 创建节点
     * @param int $userId 用户ID
     * @param int|null $parentNodeId 父节点ID（3叉树结构中的父节点）
     * @param int|null $realPromoterUserId 实际推广人用户ID（扫码来源）
     * @return array 节点信息
     * @throws \Exception
     * @author Tab
     * @date 2025/12/16
     */
    public static function createNode($userId, $parentNodeId = null, $realPromoterUserId = null)
    {
        Db::startTrans();
        try {
            // 1. 检查用户是否已有节点
            $existNode = TreeNode::where('user_id', $userId)->findOrEmpty();
            if (!$existNode->isEmpty()) {
                Db::commit();
                return $existNode->toArray();
            }
            
            // 2. 如果没有父节点，创建根节点
            if (empty($parentNodeId)) {
                $nodeData = [
                    'user_id' => $userId,
                    'parent_node_id' => null,
                    'root_node_id' => null,
                    'real_promoter_id' => null,
                    'real_promoter_node_id' => null,
                    'real_promoter_name' => null,
                    'position_index' => 0,
                    'level' => 0,
                    'node_path' => '',
                    'status' => TreeNodeStatusEnum::CONFIRMED,
                    'confirm_time' => time(),
                    'node_type' => TreeNodeTypeEnum::REAL_USER,
                    'direct_children_count' => 0,
                    'total_descendants_count' => 0,
                    'real_promoter_count' => 0,
                    'create_time' => time(),
                ];
                
                $node = TreeNode::create($nodeData);
                
                // 更新root_node_id和node_path
                TreeNode::update([
                    'root_node_id' => $node->id,
                    'node_path' => $node->id,
                ], ['id' => $node->id]);
                
                Db::commit();
                return TreeNode::find($node->id)->toArray();
            }
            
            // 3. 有父节点，分配位置
            $position = self::allocatePosition($parentNodeId);
            $actualParentNode = self::getNodeById($position['parent_node_id']);
            
            // 4. 获取实际推广人信息
            $realPromoterNodeId = null;
            $realPromoterName = null;
            if ($realPromoterUserId) {
                $realPromoterUser = User::findOrEmpty($realPromoterUserId);
                $realPromoterNodeId = $realPromoterUser->tree_node_id;
                $realPromoterName = $realPromoterUser->nickname;
            }
            
            // 5. 构建节点路径
            $nodePath = $actualParentNode['node_path'] . ',' . $position['parent_node_id'];
            
            // 6. 创建节点
            $nodeData = [
                'user_id' => $userId,
                'parent_node_id' => $position['parent_node_id'],
                'root_node_id' => $actualParentNode['root_node_id'],
                'real_promoter_id' => $realPromoterUserId,
                'real_promoter_node_id' => $realPromoterNodeId,
                'real_promoter_name' => $realPromoterName,
                'position_index' => $position['position_index'],
                'level' => $position['level'],
                'node_path' => $nodePath,
                'status' => TreeNodeStatusEnum::CONFIRMED,
                'confirm_time' => time(),
                'node_type' => TreeNodeTypeEnum::REAL_USER,
                'direct_children_count' => 0,
                'total_descendants_count' => 0,
                'real_promoter_count' => 0,
                'create_time' => time(),
            ];
            
            $node = TreeNode::create($nodeData);
            
            // 7. 更新父节点及祖先节点的统计信息
            self::updateAncestorStatistics($node->id);
            
            // 8. 更新实际推广人的推广数量
            if ($realPromoterNodeId) {
                self::updateRealPromoterCount($realPromoterNodeId);
            }
            
            Db::commit();
            return $node->toArray();
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }
    
    /**
     * @notes 分配节点位置
     * @param int $parentNodeId 父节点ID
     * @return array 位置信息
     * @throws \Exception
     * @author Tab
     * @date 2025/12/16
     */
    public static function allocatePosition($parentNodeId)
    {
        $parentNode = self::getNodeById($parentNodeId);
        if (!$parentNode) {
            throw new \Exception('父节点不存在');
        }
        
        // 1. 检查父节点的直接子节点数量
        $directChildrenCount = TreeNode::where([
            'parent_node_id' => $parentNodeId,
            'status' => TreeNodeStatusEnum::CONFIRMED,
        ])->count();
        
        // 2. 如果少于3个，直接分配
        if ($directChildrenCount < 3) {
            return [
                'parent_node_id' => $parentNodeId,
                'position_index' => $directChildrenCount + 1,
                'level' => $parentNode['level'] + 1,
            ];
        }
        
        // 3. 如果已满3个，使用循环分配
        return self::allocateCyclicPosition($parentNode);
    }
    
    /**
     * @notes 循环分配算法
     * @param array $parentNode 父节点
     * @return array
     * @throws \Exception
     * @author Tab
     * @date 2025/12/16
     */
    private static function allocateCyclicPosition($parentNode)
    {
        // 1. 获取父节点的3个直接子节点
        $children = TreeNode::where([
            'parent_node_id' => $parentNode['id'],
            'status' => TreeNodeStatusEnum::CONFIRMED,
        ])->order('position_index', 'asc')->select()->toArray();
        
        if (count($children) < 3) {
            throw new \Exception('子节点数量不足3个');
        }
        
        // 2. 计算总后代数量
        $totalDescendants = $parentNode['total_descendants_count'];
        
        // 3. 计算应该分配到哪个分支（0, 1, 2）
        $branchIndex = ($totalDescendants - 3) % 3;
        $targetChild = $children[$branchIndex];
        
        // 4. 递归分配到目标子节点
        return self::allocatePosition($targetChild['id']);
    }
    
    /**
     * @notes 根据用户ID获取节点
     * @param int $userId
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getNodeByUserId($userId)
    {
        $node = TreeNode::where('user_id', $userId)->findOrEmpty();
        return $node->isEmpty() ? [] : $node->toArray();
    }
    
    /**
     * @notes 根据节点ID获取节点
     * @param int $nodeId
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getNodeById($nodeId)
    {
        $node = TreeNode::findOrEmpty($nodeId);
        return $node->isEmpty() ? [] : $node->toArray();
    }
    
    /**
     * @notes 更新节点状态
     * @param int $nodeId
     * @param int $status
     * @return bool
     * @author Tab
     * @date 2025/12/16
     */
    public static function updateNodeStatus($nodeId, $status)
    {
        return TreeNode::update([
            'status' => $status,
            'update_time' => time(),
        ], ['id' => $nodeId]);
    }
    
    /**
     * @notes 获取根节点数量
     * @return int
     * @author Tab
     * @date 2025/12/18
     */
    public static function getRootNodeCount()
    {
        return \app\common\model\TreeNode::where('level', 0)
            ->where('status', TreeNodeStatusEnum::CONFIRMED)
            ->count();
    }

    /**
     * @notes 创建根节点（后台手动设置）
     * @param int $userId 用户ID
     * @return array 节点信息
     * @throws \Exception
     * @author Tab
     * @date 2025/12/18
     */
    public static function createRootNode($userId)
    {
        Db::startTrans();
        try {
            // 1. 检查用户是否已有节点
            $user = User::findOrEmpty($userId);
            if (!empty($user->tree_node_id)) {
                throw new \Exception('该用户已有推广关系，不能设置为根节点');
            }
            
            // 2. 创建根节点
            $nodeData = [
                'user_id' => $userId,
                'parent_node_id' => null,
                'root_node_id' => null,
                'real_promoter_id' => null,
                'real_promoter_node_id' => null,
                'real_promoter_name' => null,
                'position_index' => 0,
                'level' => 0,
                'node_path' => '',
                'status' => TreeNodeStatusEnum::CONFIRMED,
                'confirm_time' => time(),
                'node_type' => TreeNodeTypeEnum::REAL_USER,
                'direct_children_count' => 0,
                'total_descendants_count' => 0,
                'real_promoter_count' => 0,
                'create_time' => time(),
            ];
            
            $node = TreeNode::create($nodeData);
            
            // 3. 更新root_node_id和node_path
            TreeNode::update([
                'root_node_id' => $node->id,
                'node_path' => $node->id,
            ], ['id' => $node->id]);
            
            // 4. 更新用户信息（锁定绑定关系）
            User::update([
                'tree_node_id' => $node->id,
                'is_relation_locked' => 1, // 根节点锁定
            ], ['id' => $userId]);
            
            Db::commit();
            return TreeNode::find($node->id)->toArray();
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }
    
    /**
     * @notes 立即建立绑定关系（扫码时调用）
     * @param int $userId 用户ID
     * @param int $promoterUserId 推广人用户ID
     * @return array 节点信息
     * @throws \Exception
     * @author Tab
     * @date 2025/12/18
     * @modified 2025/12/21 - 支持购买前更改绑定关系（只更新推荐人，不删除节点）
     */
    public static function bindRelation($userId, $promoterUserId)
    {
        Db::startTrans();
        try {
            $user = User::findOrEmpty($userId);
            
            // 1. 检查是否已有节点
            if (!empty($user->tree_node_id)) {
                // 检查是否已锁定（已购买商品）
                if ($user->is_relation_locked == 1) {
                    throw new \Exception('您已购买商品，绑定关系已锁定，不能更改');
                }
                
                // 检查是否有子节点（有子节点不能更改，会破坏三叉树结构）
                $existNode = self::getNodeById($user->tree_node_id);
                
                // 【重要修改】只有同时满足以下两个条件才不能更改：
                // 1. 有子节点（direct_children_count > 0）
                // 2. 已购买商品（is_relation_locked == 1 或 first_purchase_time > 0）
                $hasPurchased = ($user->is_relation_locked == 1) || (!empty($user->first_purchase_time));
                
                if ($existNode['direct_children_count'] > 0 && $hasPurchased) {
                    throw new \Exception('您已有下级用户且已购买商品，不能更改推荐人');
                }
                
                // 如果只有子节点但没购买，或者只购买了但没子节点，都可以更改
                // 只更新推荐人信息，不删除节点
                self::updatePromoter($user->tree_node_id, $promoterUserId);
                
                Db::commit();
                return self::getNodeById($user->tree_node_id);
            }
            
            // 2. 没有节点，检查推广人
            if ($userId == $promoterUserId) {
                throw new \Exception('不能绑定自己为推广人');
            }
            
            $promoterUser = User::findOrEmpty($promoterUserId);
            if ($promoterUser->isEmpty()) {
                throw new \Exception('推广人不存在');
            }
            
            // 3. 如果推广人没有节点，先创建根节点
            if (empty($promoterUser->tree_node_id)) {
                $promoterNode = self::createRootNode($promoterUserId);
                $promoterNodeId = $promoterNode['id'];
            } else {
                $promoterNodeId = $promoterUser->tree_node_id;
            }
            
            // 4. 创建新节点
            $newNode = self::createNode($userId, $promoterNodeId, $promoterUserId);
            
            // 5. 更新用户信息（未锁定状态）
            User::update([
                'tree_node_id' => $newNode['id'],
                'is_relation_locked' => 0, // 未锁定，可以更改
                // 兼容旧字段
                'first_leader' => self::getFirstLeader($newNode['id']),
                'second_leader' => self::getSecondLeader($newNode['id']),
                'third_leader' => self::getThirdLeader($newNode['id']),
            ], ['id' => $userId]);
            
            Db::commit();
            return $newNode;
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }
    
    /**
     * @notes 更新推荐人（用于更改绑定关系，不删除节点，保持树结构）
     * @param int $nodeId 节点ID
     * @param int $newPromoterUserId 新推荐人用户ID
     * @return bool
     * @throws \Exception
     * @author Tab
     * @date 2025/12/21
     */
    private static function updatePromoter($nodeId, $newPromoterUserId)
    {
        Db::startTrans();
        try {
            $node = self::getNodeById($nodeId);
            if (empty($node)) {
                throw new \Exception('节点不存在');
            }
            
            // 检查新推荐人
            $newPromoterUser = User::findOrEmpty($newPromoterUserId);
            if ($newPromoterUser->isEmpty()) {
                throw new \Exception('推荐人不存在');
            }
            
            // 不能绑定自己
            if ($node['user_id'] == $newPromoterUserId) {
                throw new \Exception('不能绑定自己为推广人');
            }
            
            // 如果新推荐人没有节点，先创建根节点
            if (empty($newPromoterUser->tree_node_id)) {
                $newPromoterNode = self::createRootNode($newPromoterUserId);
                $newPromoterNodeId = $newPromoterNode['id'];
            } else {
                $newPromoterNodeId = $newPromoterUser->tree_node_id;
            }
            
            // 检查是否会形成循环引用（新推荐人不能是当前用户的下级）
            $newPromoterNode = self::getNodeById($newPromoterNodeId);
            if (!empty($newPromoterNode['node_path']) && 
                strpos($newPromoterNode['node_path'], (string)$nodeId) !== false) {
                throw new \Exception('不能绑定自己的下级用户为推荐人');
            }
            
            // 保存旧的推荐人信息（用于更新统计）
            $oldRealPromoterNodeId = $node['real_promoter_node_id'];
            
            // 只更新推荐人相关字段，不改变三叉树结构（parent_node_id, level, position_index等保持不变）
            TreeNode::update([
                'real_promoter_id' => $newPromoterUserId,
                'real_promoter_node_id' => $newPromoterNodeId,
                'real_promoter_name' => $newPromoterUser->nickname,
                'update_time' => time(),
            ], ['id' => $nodeId]);
            
            // 更新旧推荐人的推广数量
            if (!empty($oldRealPromoterNodeId)) {
                self::updateRealPromoterCount($oldRealPromoterNodeId);
            }
            
            // 更新新推荐人的推广数量
            self::updateRealPromoterCount($newPromoterNodeId);
            
            // 更新用户表的兼容字段（first_leader等保持不变，因为三叉树结构没变）
            // 只更新推荐人相关信息
            
            Db::commit();
            return true;
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }
    

    


    
    /**
     * @notes 标记节点为失效
     * @param int $nodeId 节点ID
     * @return bool
     * @author Tab
     * @date 2025/12/18
     */
    public static function invalidateNode($nodeId)
    {
        return TreeNode::update([
            'status' => TreeNodeStatusEnum::INVALID,
            'invalid_time' => time(),
            'update_time' => time(),
        ], ['id' => $nodeId]);
    }
    
    /**
     * @notes 检查用户是否有节点
     * @param int $userId 用户ID
     * @return bool
     * @author Tab
     * @date 2025/12/18
     */
    public static function hasNode($userId)
    {
        $user = User::findOrEmpty($userId);
        return !empty($user->tree_node_id);
    }
    
    /**
     * @notes 检查用户是否在端点（没有子节点）
     * @param int $userId 用户ID
     * @return bool
     * @author Tab
     * @date 2025/12/18
     */
    public static function isEndpoint($userId)
    {
        $user = User::findOrEmpty($userId);
        if (empty($user->tree_node_id)) {
            return false; // 没有节点，不是端点
        }
        
        $node = self::getNodeById($user->tree_node_id);
        if (empty($node)) {
            return false;
        }
        
        // 检查是否有直接子节点
        return $node['direct_children_count'] == 0;
    }
    
    /**
     * @notes 获取用户的绑定状态信息
     * @param int $userId 用户ID
     * @return array
     * @author Tab
     * @date 2025/12/18
     */
    public static function getUserBindingStatus($userId)
    {
        $user = User::findOrEmpty($userId);
        
        if ($user->isEmpty()) {
            return [
                'exists' => false,
                'message' => '用户不存在',
            ];
        }
        
        // 基本信息
        $status = [
            'user_id' => $userId,
            'has_node' => !empty($user->tree_node_id),
            'is_locked' => $user->is_relation_locked == 1,
            'can_change' => $user->is_relation_locked == 0,
            'first_purchase_time' => $user->first_purchase_time,
        ];
        
        // 如果有节点，获取节点详细信息
        if (!empty($user->tree_node_id)) {
            $node = self::getNodeById($user->tree_node_id);
            
            if (!empty($node)) {
                $status['node_info'] = [
                    'node_id' => $node['id'],
                    'level' => $node['level'],
                    'position_index' => $node['position_index'],
                    'is_root' => empty($node['parent_node_id']),
                    'is_endpoint' => $node['direct_children_count'] == 0,
                    'direct_children_count' => $node['direct_children_count'],
                    'total_descendants_count' => $node['total_descendants_count'],
                    'real_promoter_count' => $node['real_promoter_count'],
                    'status' => $node['status'],
                    'confirm_time' => $node['confirm_time'],
                ];
                
                // 推广人信息
                if (!empty($node['real_promoter_id'])) {
                    $promoter = User::findOrEmpty($node['real_promoter_id']);
                    $status['promoter_info'] = [
                        'user_id' => $node['real_promoter_id'],
                        'nickname' => $promoter->nickname ?? '',
                        'avatar' => $promoter->avatar ?? '',
                    ];
                }
                
                // 父节点信息（3叉树结构中的父节点）
                if (!empty($node['parent_node_id'])) {
                    $parentNode = self::getNodeById($node['parent_node_id']);
                    if (!empty($parentNode)) {
                        $parentUser = User::findOrEmpty($parentNode['user_id']);
                        $status['parent_node_info'] = [
                            'node_id' => $parentNode['id'],
                            'user_id' => $parentNode['user_id'],
                            'nickname' => $parentUser->nickname ?? '',
                        ];
                    }
                }
            }
        }
        
        // 状态描述
        if (!$status['has_node']) {
            $status['message'] = '未建立推广关系';
        } elseif ($status['is_locked']) {
            $status['message'] = '绑定关系已锁定（已购买）';
        } else {
            $status['message'] = '绑定关系未锁定（可更换）';
        }
        
        return $status;
    }
    
    /**
     * @notes 检查用户是否可以购买商品（是否在端点）
     * @param int $userId 用户ID
     * @return array ['can_buy' => bool, 'message' => string, 'node_info' => array]
     * @author Tab
     * @date 2025/12/18
     */
    public static function checkCanBuyGoods($userId)
    {
        $user = User::findOrEmpty($userId);
        
        // 1. 检查用户是否有节点
        if (empty($user->tree_node_id)) {
            return [
                'can_buy' => false,
                'message' => '您还未建立推广关系，请先扫码绑定推广人',
                'reason' => 'no_node',
            ];
        }
        
        // 2. 获取节点信息
        $node = self::getNodeById($user->tree_node_id);
        if (empty($node)) {
            return [
                'can_buy' => false,
                'message' => '节点信息异常',
                'reason' => 'node_error',
            ];
        }
        
        // 3. 检查是否在端点（没有子节点）
        if ($node['direct_children_count'] > 0) {
            return [
                'can_buy' => false,
                'message' => '您已有下级用户，不能购买商品',
                'reason' => 'has_children',
                'node_info' => [
                    'direct_children_count' => $node['direct_children_count'],
                    'total_descendants_count' => $node['total_descendants_count'],
                ],
            ];
        }
        
        // 4. 可以购买
        return [
            'can_buy' => true,
            'message' => '可以购买',
            'node_info' => [
                'node_id' => $node['id'],
                'level' => $node['level'],
                'is_endpoint' => true,
            ],
        ];
    }
    
    /**
     * @notes 获取直接子节点
     * @param int $nodeId
     * @param int|null $status
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getDirectChildren($nodeId, $status = null)
    {
        $where = ['parent_node_id' => $nodeId];
        if ($status !== null) {
            $where['status'] = $status;
        }
        
        return TreeNode::where($where)
            ->order('position_index', 'asc')
            ->select()
            ->toArray();
    }
    
    /**
     * @notes 获取所有后代节点
     * @param int $nodeId
     * @param int|null $status
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getAllDescendants($nodeId, $status = null)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node)) {
            return [];
        }
        
        $where = [
            ['node_path', 'like', '%' . $nodeId . '%'],
        ];
        if ($status !== null) {
            $where[] = ['status', '=', $status];
        }
        
        return TreeNode::where($where)->select()->toArray();
    }
    
    /**
     * @notes 获取节点路径（从根到当前节点）
     * @param int $nodeId
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getNodePath($nodeId)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node) || empty($node['node_path'])) {
            return [];
        }
        
        $nodeIds = explode(',', $node['node_path']);
        return TreeNode::whereIn('id', $nodeIds)
            ->order('level', 'asc')
            ->select()
            ->toArray();
    }
    
    /**
     * @notes 更新祖先节点的统计信息
     * @param int $nodeId
     * @return void
     * @author Tab
     * @date 2025/12/16
     */
    private static function updateAncestorStatistics($nodeId)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node) || empty($node['node_path'])) {
            return;
        }
        
        // 获取所有祖先节点ID
        $ancestorIds = explode(',', $node['node_path']);
        
        foreach ($ancestorIds as $ancestorId) {
            if (empty($ancestorId)) continue;
            
            // 更新直接子节点数量
            $directCount = TreeNode::where([
                'parent_node_id' => $ancestorId,
                'status' => TreeNodeStatusEnum::CONFIRMED,
            ])->count();
            
            // 更新总后代数量
            $totalCount = TreeNode::where([
                ['node_path', 'like', '%' . $ancestorId . '%'],
                ['status', '=', TreeNodeStatusEnum::CONFIRMED],
                ['id', '<>', $ancestorId], // 排除自己
            ])->count();
            
            TreeNode::update([
                'direct_children_count' => $directCount,
                'total_descendants_count' => $totalCount,
                'update_time' => time(),
            ], ['id' => $ancestorId]);
        }
    }
    
    /**
     * @notes 获取节点统计信息
     * @param int $nodeId
     * @return array|null
     * @author Tab
     * @date 2025/12/16
     */
    public static function getNodeStatistics($nodeId)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node)) {
            return null;
        }
        
        return [
            'direct_children_count' => $node['direct_children_count'],
            'total_descendants_count' => $node['total_descendants_count'],
            'real_promoter_count' => $node['real_promoter_count'],
            'level' => $node['level'],
            'position_index' => $node['position_index'],
        ];
    }
    
    /**
     * @notes 更新实际推广人的推广数量
     * @param int $realPromoterNodeId
     * @return void
     * @author Tab
     * @date 2025/12/16
     */
    private static function updateRealPromoterCount($realPromoterNodeId)
    {
        $count = TreeNode::where([
            'real_promoter_node_id' => $realPromoterNodeId,
            'status' => TreeNodeStatusEnum::CONFIRMED,
        ])->count();
        
        TreeNode::update([
            'real_promoter_count' => $count,
            'update_time' => time(),
        ], ['id' => $realPromoterNodeId]);
    }
    
    /**
     * @notes 获取我实际推广的用户列表
     * @param int $nodeId 节点ID
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getMyRealPromotedUsers($nodeId)
    {
        return TreeNode::alias('tn')
            ->join('user u', 'u.id = tn.user_id')
            ->where('tn.real_promoter_node_id', $nodeId)
            ->where('tn.status', TreeNodeStatusEnum::CONFIRMED)
            ->field('tn.id as node_id, tn.user_id, u.nickname, u.avatar, u.level, tn.confirm_time, tn.level as tree_level')
            ->order('tn.confirm_time', 'desc')
            ->select()
            ->toArray();
    }
    
    /**
     * @notes 获取一级上级（兼容旧字段）
     * @param int $nodeId
     * @return int
     * @author Tab
     * @date 2025/12/16
     */
    private static function getFirstLeader($nodeId)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node) || empty($node['parent_node_id'])) {
            return 0;
        }
        
        $parentNode = self::getNodeById($node['parent_node_id']);
        return $parentNode['user_id'] ?? 0;
    }
    
    /**
     * @notes 获取二级上级（兼容旧字段）
     * @param int $nodeId
     * @return int
     * @author Tab
     * @date 2025/12/16
     */
    private static function getSecondLeader($nodeId)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node) || empty($node['parent_node_id'])) {
            return 0;
        }
        
        $parentNode = self::getNodeById($node['parent_node_id']);
        if (empty($parentNode) || empty($parentNode['parent_node_id'])) {
            return 0;
        }
        
        $grandParentNode = self::getNodeById($parentNode['parent_node_id']);
        return $grandParentNode['user_id'] ?? 0;
    }
    
    /**
     * @notes 获取三级上级（兼容旧字段）
     * @param int $nodeId
     * @return int
     * @author Tab
     * @date 2025/12/16
     */
    private static function getThirdLeader($nodeId)
    {
        $node = self::getNodeById($nodeId);
        if (empty($node) || empty($node['parent_node_id'])) {
            return 0;
        }
        
        $parentNode = self::getNodeById($node['parent_node_id']);
        if (empty($parentNode) || empty($parentNode['parent_node_id'])) {
            return 0;
        }
        
        $grandParentNode = self::getNodeById($parentNode['parent_node_id']);
        if (empty($grandParentNode) || empty($grandParentNode['parent_node_id'])) {
            return 0;
        }
        
        $greatGrandParentNode = self::getNodeById($grandParentNode['parent_node_id']);
        return $greatGrandParentNode['user_id'] ?? 0;
    }
    
    /**
     * @notes 计算佣金（从第2层开始逐层往上找，找到第一个符合条件的就停止）
     * @param int $nodeId 购买用户的节点ID
     * @param float $serviceFeeAmount 服务费金额（不是订单金额）
     * @return array 佣金分配列表
     * @author Tab
     * @date 2025/12/18
     * @modified 2025/12/25 - 改为基于服务费金额计算佣金
     * 
     * 返佣规则说明：
     * - 购买用户在第0层（自己）
     * - 第1层（直接上级）：跳过，不检查
     * - 从第2层开始：逐层检查，找到第一个等级>=购买用户等级的上级就停止
     * - 第2层不符合 → 检查第3层
     * - 第3层不符合 → 检查第4层
     * - 以此类推，直到找到第一个符合条件的上级
     * 
     * 等级检查逻辑：
     * - 上级等级 >= 购买用户等级：获得佣金，停止查找
     * - 上级等级 < 购买用户等级：不获得佣金，继续检查下一层
     * 
     * 佣金金额：
     * - 符合条件的上级获得100%的服务费金额
     * - 例如：服务费20元，符合条件的上级获得20元
     * 
     * 重要：佣金只返一次，找到第一个符合条件的上级就停止
     */
    /**
     * @notes 计算佣金（从第2层开始逐层往上找，找到第一个符合条件的就停止）
     * @param int $nodeId 购买用户的节点ID
     * @param float $serviceFeeAmount 服务费金额（不是订单金额）
     * @return array 佣金分配列表
     * @author Tab
     * @date 2025/12/18
     * @modified 2025/12/25 - 改为基于服务费金额计算佣金
     * 
     * 返佣规则说明：
     * - 购买用户在第0层（自己）
     * - 第1层（直接上级）：跳过，不检查
     * - 从第2层开始：逐层检查，找到第一个等级>=购买用户等级的上级就停止
     * - 第2层不符合 → 检查第3层
     * - 第3层不符合 → 检查第4层
     * - 以此类推，直到找到第一个符合条件的上级
     * 
     * 等级检查逻辑：
     * - 上级等级 >= 购买用户等级：获得佣金，停止
     * - 上级等级 < 购买用户等级：不获得佣金，继续检查下一层
     * 
     * 佣金金额：
     * - 符合条件的上级获得100%的服务费金额
     * - 例如：服务费20元，符合条件的上级获得20元
     * 
     * 重要：佣金只返一次，找到第一个符合条件的上级就停止
     */
    public static function calculateCommission($nodeId, $serviceFeeAmount)
    {
        return self::calculateCommissionWithOrder($nodeId, $serviceFeeAmount, '', 0);
    }
    
    /**
     * @notes 计算佣金（带订单信息，用于发送消息通知）
     * @param int $nodeId 购买用户的节点ID
     * @param float $serviceFeeAmount 服务费金额
     * @param string $orderSn 订单编号
     * @param int $orderId 订单ID
     * @return array 佣金分配列表
     * @author Kiro
     * @date 2024/12/26
     */
    public static function calculateCommissionWithOrder($nodeId, $serviceFeeAmount, $orderSn = '', $orderId = 0)
    {
        $commissions = [];
        
        // 1. 获取节点路径（所有上级节点）
        $nodePath = self::getNodePath($nodeId);
        
        // 2. 获取购买用户的等级
        $buyerNode = self::getNodeById($nodeId);
        $buyerUser = User::findOrEmpty($buyerNode['user_id']);
        $buyerLevel = $buyerUser->level ?? 0;
        $buyerNickname = $buyerUser->nickname ?? '';
        
        // 3. 从第2层开始逐层往上找（只返一次）
        $layer = 0; // 层级计数器
        $foundCommission = false; // 是否已找到符合条件的上级
        
        foreach ($nodePath as $ancestorNode) {
            // 跳过自己
            if ($ancestorNode['id'] == $nodeId) {
                continue;
            }
            
            $layer++; // 层级+1
            
            // 【重要】跳过第1层（直接上级），从第2层开始检查
            if ($layer == 1) {
                continue; // 第1层跳过
            }
            
            // 从第2层开始，逐层检查（不跳过任何层级）
            // 获取上级用户信息
            $ancestorUser = User::findOrEmpty($ancestorNode['user_id']);
            
            // 【新增】跳过机器人用户
            if (!$ancestorUser->isEmpty() && $ancestorUser->is_robot == 1) {
                \think\facade\Log::write("跳过机器人用户：user_id={$ancestorUser->id}, layer={$layer}", 'TreeNodeService');
                continue; // 机器人跳过，继续检查下一层
            }
            
            $ancestorLevel = $ancestorUser->level ?? 0;
            $ancestorNickname = $ancestorUser->nickname ?? '';
            
            // 【等级检查】上级等级必须 >= 购买用户等级
            // 如果等级不符，不给佣金，继续检查下一层
            if ($ancestorLevel < $buyerLevel) {
                // 【新增】发送等级不足通知
                send_system_message('commission_level_insufficient', $ancestorUser->id, [
                    'buyer_nickname' => $buyerNickname,
                    'current_level' => $ancestorLevel,
                    'required_level' => $buyerLevel,
                    'amount' => number_format($serviceFeeAmount, 2),
                    'order_sn' => $orderSn,
                ]);
                
                \think\facade\Log::write("等级不足：user_id={$ancestorUser->id}, 当前等级={$ancestorLevel}, 需要等级={$buyerLevel}", 'TreeNodeService');
                continue; // 等级不符，继续检查下一层（第3层、第4层...）
            }
            
            // 找到第一个符合条件的上级，计算佣金
            $ratio = self::getCommissionRatio($ancestorLevel, $layer);
            
            if ($ratio > 0) {
                // 佣金 = 服务费金额 * 比例 / 100
                // 默认比例是100，即获得100%的服务费
                $commission = $serviceFeeAmount * $ratio / 100;
                
                $commissions[] = [
                    'node_id' => $ancestorNode['id'],
                    'user_id' => $ancestorNode['user_id'],
                    'level' => $ancestorLevel,
                    'layer' => $layer, // 层级（2,3,4,5...）
                    'ratio' => $ratio,
                    'commission' => $commission,
                ];
                
                // 【新增】发送佣金到账通知
                send_system_message('commission_received', $ancestorUser->id, [
                    'amount' => number_format($commission, 2),
                    'buyer_nickname' => $buyerNickname,
                    'buyer_id' => $buyerUser->id,
                    'order_sn' => $orderSn,
                    'order_id' => $orderId,
                ]);
                
                $foundCommission = true;
                
                // 【重要】佣金只返一次，找到第一个符合条件的就停止
                break;
            }
        }
        
        return $commissions;
    }
    
    /**
     * @notes 获取佣金比例
     * @param int $userLevel 用户等级
     * @param int $layer 层级（2,3,4,5...）
     * @return float 佣金比例
     * @author Tab
     * @date 2025/12/16
     * @modified 2025/12/25 - 说明改为基于服务费
     */
    private static function getCommissionRatio($userLevel, $layer)
    {
        // 佣金比例是100%，表示获得100%的服务费金额
        // 例如：服务费20元，比例100%，佣金=20元
        // 这里可以根据配置表动态获取
        // 示例：所有等级所有层级都是100%服务费
        return 100;
        
        // 如果需要根据等级和层级设置不同比例，可以使用以下配置：
        // $ratioConfig = [
        //     1 => [2 => 100, 3 => 100, 4 => 100],  // 等级1：所有层级100%服务费
        //     2 => [2 => 100, 3 => 100, 4 => 100],  // 等级2：所有层级100%服务费
        //     3 => [2 => 100, 3 => 100, 4 => 100],  // 等级3：所有层级100%服务费
        // ];
        // return $ratioConfig[$userLevel][$layer] ?? 100;
    }
    
    /**
     * @notes 分配佣金（订单支付成功后调用）
     * @param int $nodeId 购买用户的节点ID
     * @param int $orderId 订单ID
     * @return bool
     * @throws \Exception
     * @author Tab
     * @date 2025/12/16
     */
    public static function distributeCommission($nodeId, $orderId)
    {
        Db::startTrans();
        try {
            // 1. 获取订单信息
            $order = \app\common\model\Order::findOrEmpty($orderId);
            if ($order->isEmpty()) {
                throw new \Exception('订单不存在');
            }
            
            // 2. 计算佣金
            $commissions = self::calculateCommission($nodeId, $order->order_amount);
            
            // 3. 创建分销订单记录
            foreach ($commissions as $commission) {
                \app\common\model\DistributionOrderGoods::create([
                    'user_id' => $commission['user_id'],
                    'node_id' => $commission['node_id'],
                    'order_id' => $orderId,
                    'level' => $commission['layer'],
                    'ratio' => $commission['ratio'],
                    'earnings' => $commission['commission'],
                    'status' => \app\common\enum\DistributionOrderGoodsEnum::UN_RETURNED,
                    'create_time' => time(),
                ]);
            }
            
            Db::commit();
            return true;
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * @notes 检查用户是否是根节点
     * @param int $userId 用户ID
     * @return bool
     * @author Tab
     * @date 2025/12/18
     */
    public static function isRootNode($userId)
    {
        $user = User::find($userId);

        if (empty($user) || empty($user->tree_node_id)) {
            return false;
        }

        $node = TreeNode::where('id', $user->tree_node_id)
            ->where('level', 0)
            ->findOrEmpty();

        return !$node->isEmpty();
    }
    
    /**
     * @notes 自动填补空缺（生成机器人）
     * @param int $parentNodeId 父节点ID
     * @param int $positionIndex 位置索引（1,2,3）
     * @return array 机器人节点信息
     * @throws \Exception
     * @author Tab
     * @date 2025/12/21
     */
    public static function autoFillVacancy($parentNodeId, $positionIndex)
    {
        Db::startTrans();
        try {
            // 1. 生成机器人用户
            $robotUser = self::createRobotUser();
            
            // 2. 获取父节点信息
            $parentNode = self::getNodeById($parentNodeId);
            if (empty($parentNode)) {
                throw new \Exception('父节点不存在');
            }
            
            // 3. 创建机器人节点
            $nodeData = [
                'user_id' => $robotUser['id'],
                'parent_node_id' => $parentNodeId,
                'root_node_id' => $parentNode['root_node_id'],
                'real_promoter_id' => $parentNode['user_id'], // 推荐人为父节点用户
                'real_promoter_node_id' => $parentNodeId,
                'real_promoter_name' => User::where('id', $parentNode['user_id'])->value('nickname'),
                'position_index' => $positionIndex,
                'level' => $parentNode['level'] + 1,
                'node_path' => $parentNode['node_path'] . ',' . $parentNodeId,
                'status' => TreeNodeStatusEnum::CONFIRMED,
                'confirm_time' => time(),
                'node_type' => TreeNodeTypeEnum::ROBOT, // 机器人类型
                'direct_children_count' => 0,
                'total_descendants_count' => 0,
                'real_promoter_count' => 0,
                'create_time' => time(),
            ];
            
            $node = TreeNode::create($nodeData);
            
            // 4. 更新用户的节点ID
            User::update([
                'tree_node_id' => $node->id,
                'is_relation_locked' => 1, // 机器人锁定
            ], ['id' => $robotUser['id']]);
            
            // 5. 更新父节点统计
            self::updateAncestorStatistics($node->id);
            
            Db::commit();
            
            \think\facade\Log::write("自动填补空缺：父节点{$parentNodeId}，位置{$positionIndex}，机器人用户{$robotUser['id']}", 'AutoFill');
            
            return $node->toArray();
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }
    
    /**
     * @notes 创建机器人用户
     * @return array 用户信息
     * @throws \Exception
     * @author Tab
     * @date 2025/12/21
     */
    private static function createRobotUser()
    {
        // 生成唯一的用户编号
        $sn = 'ROBOT' . date('YmdHis') . rand(1000, 9999);
        
        // 生成随机手机号
        $mobile = '1' . rand(3, 9) . rand(100000000, 999999999);
        
        // 创建机器人用户
        $userData = [
            'sn' => $sn,
            'nickname' => 'Robot-' . substr($sn, -8),
            'account' => $mobile,
            'mobile' => $mobile,
            'password' => create_password('robot123456'), // 统一密码
            'avatar' => '/static/default_avatar.png', // 默认头像
            'level' => 1, // 普通等级
            'is_robot' => 1, // 标记为机器人
            'is_relation_locked' => 1, // 锁定
            'create_time' => time(),
        ];
        
        $user = User::create($userData);
        
        return $user->toArray();
    }
    
    /**
     * @notes 检查并填补空缺
     * @param int $parentNodeId 父节点ID
     * @return array 填补结果
     * @author Tab
     * @date 2025/12/21
     */
    public static function checkAndFillVacancies($parentNodeId)
    {
        $result = [
            'filled' => 0,
            'positions' => []
        ];
        
        // 获取父节点的所有子节点
        $children = TreeNode::where('parent_node_id', $parentNodeId)
            ->where('status', TreeNodeStatusEnum::CONFIRMED)
            ->column('position_index');
        
        // 检查3个位置是否都有节点
        for ($i = 1; $i <= 3; $i++) {
            if (!in_array($i, $children)) {
                // 位置空缺，自动填补
                try {
                    $robotNode = self::autoFillVacancy($parentNodeId, $i);
                    $result['filled']++;
                    $result['positions'][] = [
                        'position' => $i,
                        'robot_node_id' => $robotNode['id'],
                        'robot_user_id' => $robotNode['user_id']
                    ];
                } catch (\Exception $e) {
                    \think\facade\Log::write("填补空缺失败：父节点{$parentNodeId}，位置{$i}，错误：" . $e->getMessage(), 'AutoFill');
                }
            }
        }
        
        return $result;
    }
    
    /**
     * @notes 处理孤儿节点（将孤儿挂载到机器人下）
     * @param int $orphanNodeId 孤儿节点ID
     * @param int $robotNodeId 机器人节点ID
     * @return bool
     * @author Tab
     * @date 2025/12/21
     */
    public static function attachOrphanToRobot($orphanNodeId, $robotNodeId)
    {
        Db::startTrans();
        try {
            $orphanNode = self::getNodeById($orphanNodeId);
            $robotNode = self::getNodeById($robotNodeId);
            
            if (empty($orphanNode) || empty($robotNode)) {
                throw new \Exception('节点不存在');
            }
            
            // 更新孤儿节点的父节点为机器人
            TreeNode::update([
                'parent_node_id' => $robotNodeId,
                'level' => $robotNode['level'] + 1,
                'node_path' => $robotNode['node_path'] . ',' . $robotNodeId,
                'update_time' => time(),
            ], ['id' => $orphanNodeId]);
            
            // 更新机器人节点的统计
            self::updateAncestorStatistics($orphanNodeId);
            
            Db::commit();
            return true;
            
        } catch (\Exception $e) {
            Db::rollback();
            \think\facade\Log::write("挂载孤儿节点失败：孤儿{$orphanNodeId}，机器人{$robotNodeId}，错误：" . $e->getMessage(), 'AutoFill');
            return false;
        }
    }
}
