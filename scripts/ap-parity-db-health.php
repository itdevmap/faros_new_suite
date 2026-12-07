<?php
if(PHP_SAPI!=='cli')exit(1);
try{$db=new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4',getenv('FAROS_SETUP_ADMIN_USER')?:'root',getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'',[PDO::ATTR_TIMEOUT=>5]);$out=[];
foreach($db->query('SHOW FULL PROCESSLIST') as $p){if($p['Command']==='Sleep')continue;$out[]=['id'=>$p['Id'],'db'=>$p['db'],'seconds'=>$p['Time'],'state'=>$p['State'],'command'=>$p['Command'],'sql_kind'=>strtok($p['Info']??'',' '),'sql_hash'=>hash('sha256',$p['Info']??'')];}echo json_encode($out).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','class'=>get_class($e)]).PHP_EOL;exit(1);}
