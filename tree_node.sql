

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- --------------------------------------------------------


CREATE TABLE `tree_node` (
  `id` int UNSIGNED NOT NULL COMMENT '节点ID',
  `user_id` int UNSIGNED NOT NULL COMMENT '用户ID',
  `parent_node_id` int UNSIGNED DEFAULT NULL COMMENT '父节点ID（3叉树结构中的父节点）',
  `root_node_id` int UNSIGNED DEFAULT NULL COMMENT '根节点ID',
  `real_promoter_id` int UNSIGNED DEFAULT NULL COMMENT '实际推广人用户ID（扫码来源）',
  `real_promoter_node_id` int UNSIGNED DEFAULT NULL COMMENT '实际推广人节点ID',
  `real_promoter_name` varchar(100) DEFAULT NULL COMMENT '实际推广人昵称（冗余字段，方便查询）',
  `position_index` tinyint(1) DEFAULT '0' COMMENT '在父节点的位置（1-3）',
  `level` int DEFAULT '0' COMMENT '节点层级（0为根节点）',
  `node_path` text COMMENT '节点路径（逗号分隔的节点ID）',
  `status` tinyint(1) DEFAULT '0' COMMENT '节点状态：0待确认 1已确认 2已失效',
  `confirm_time` int DEFAULT NULL COMMENT '确认时间',
  `invalid_time` int DEFAULT NULL COMMENT '失效时间',
  `node_type` tinyint(1) DEFAULT '1' COMMENT '节点类型：1真实用户 2机器人',
  `direct_children_count` int DEFAULT '0' COMMENT '直接子节点数量',
  `total_descendants_count` int DEFAULT '0' COMMENT '所有后代节点数量',
  `real_promoter_count` int DEFAULT '0' COMMENT '实际推广的用户数量',
  `create_time` int DEFAULT NULL COMMENT '创建时间',
  `update_time` int DEFAULT NULL COMMENT '更新时间',
  `delete_time` int DEFAULT NULL COMMENT '删除时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='3叉树节点表';

--
-- 转储表的索引
--

--
-- 表的索引 `tree_node`
--
ALTER TABLE `tree_node`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_parent_node_id` (`parent_node_id`),
  ADD KEY `idx_root_node_id` (`root_node_id`),
  ADD KEY `idx_real_promoter_id` (`real_promoter_id`),
  ADD KEY `idx_real_promoter_node_id` (`real_promoter_node_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_level` (`level`);

--
-- 在导出的表使用AUTO_INCREMENT
--

--
-- 使用表AUTO_INCREMENT `tree_node`
--
ALTER TABLE `ree_node`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '节点ID';
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
