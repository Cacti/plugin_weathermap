<?php

it('node label rendering and round trip', function () {
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../support/NodeLabelPositionRegression.php') . ' 2>&1', $lines, $status);
	expect($status)->toBe(0)
		->and(implode("\n", $lines))->toContain('PASS:');
 
});

it('comment colours and map style isolation', function () {
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../support/CommentColourLocationRegression.php') . ' 2>&1', $lines, $status);
	expect($status)->toBe(0)
		->and(implode("\n", $lines))->toContain('PASS:');
 
});

it('graph files are restricted to permitted graphs', function () {
  if(!function_exists('is_graph_allowed')){function is_graph_allowed($id){return $id===1;}}
  require_once __DIR__.'/../../lib/editor.inc.php';
  $GLOBALS['__test_nfilter_request']=['term'=>'','graph_ids'=>'1,2','include_rrds'=>'1','paged'=>'1'];
  $GLOBALS['__test_db_fetch_assoc_prepared']=static function($sql,$params){
   if(strpos($sql,'SELECT DISTINCT gtg.')!==false)return [['id'=>1,'title'=>'Allowed'],['id'=>2,'title'=>'Denied']];
   expect($params)->toBe([1]);
   return [['id'=>1,'path'=>'<path_rra>/router_ping.rrd'],['id'=>1,'path'=>'<path_rra>/router_ping.rrd'],['id'=>1,'path'=>'C:\\rra\\other.rrd'],['id'=>2,'path'=>'denied.rrd'],['id'=>1,'path'=>'']];
  };
  ob_start();display_graphs();$data=json_decode(ob_get_clean(),true);
  expect($data['items'])->toHaveCount(1);expect($data['items'][0]['rrds'])->toBe(['router_ping.rrd','other.rrd']);
 
});
