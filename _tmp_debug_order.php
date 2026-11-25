<?php
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\ApiConnection;
use Omnichannel\Addons\AiPrompt\Models\SeoAiModel;
use Omnichannel\Addons\AiPrompt\Models\AiModelCapabilityRow;
use Omnichannel\Addons\AiPrompt\Services\AiModelPriorityService;
use Omnichannel\Addons\AiPrompt\Services\AiRoutingTargetService;
use Omnichannel\Addons\AiPrompt\Services\ModelCapabilityRegistry;
use Omnichannel\Addons\AiPrompt\Support\AiExecutionProfile;
use Omnichannel\Addons\AiPrompt\Support\AiModelArea;
use Omnichannel\Addons\AiPrompt\Support\AiModelCapability;
use Omnichannel\Addons\AiPrompt\Support\ApiConnectionProviders;
use Omnichannel\Addons\AiPrompt\DataTransfer\AiRoutingContext;
use Omnichannel\Addons\Seo\Support\AiModelCategory;

Schema::dropIfExists("ai_model_capabilities");
Schema::dropIfExists("seo_ai_models");
Schema::dropIfExists("api_connections");
Schema::dropIfExists("wp_options");
Schema::create("api_connections", function (Blueprint $t) {
  $t->id(); $t->unsignedBigInteger("user_id")->nullable(); $t->string("provider"); $t->string("name");
  $t->text("api_key")->nullable(); $t->boolean("is_global")->default(false); $t->string("status")->default("active");
  $t->json("metadata")->nullable(); $t->timestamps();
});
Schema::create("seo_ai_models", function (Blueprint $t) {
  $t->id(); $t->unsignedBigInteger("api_connection_id"); $t->string("category")->nullable();
  $t->string("raw_model_name"); $t->string("display_name")->nullable(); $t->unsignedInteger("priority")->default(100);
  $t->string("status")->default("active"); $t->boolean("is_hidden")->default(false); $t->json("capabilities")->nullable(); $t->timestamps();
});
Schema::create("ai_model_capabilities", function (Blueprint $t) {
  $t->id(); $t->unsignedBigInteger("api_connection_id")->nullable(); $t->unsignedBigInteger("seo_ai_model_id")->nullable();
  $t->string("model_key"); $t->string("capability"); $t->string("source")->default("built_in"); $t->boolean("enabled")->default(true);
  $t->json("metadata")->nullable(); $t->timestamps();
});
Schema::create("wp_options", function (Blueprint $t) {
  $t->id(); $t->string("option_name")->unique(); $t->longText("option_value")->nullable(); $t->string("autoload")->default("no"); $t->timestamps();
});

$p = new AiModelPriorityService();
$t = new AiRoutingTargetService(new ModelCapabilityRegistry(), priorities: $p);
$conn = ApiConnection::query()->create(["user_id"=>2,"provider"=>"deepseek","name"=>"DS","api_key"=>"sk-test-key-long-enough","status"=>"active","is_global"=>false,"metadata"=>[]]);
$chat = SeoAiModel::query()->create(["api_connection_id"=>$conn->id,"category"=>AiModelCategory::DEEPSEEK_CHAT,"raw_model_name"=>"deepseek-chat","display_name"=>"deepseek-chat","priority"=>10,"status"=>"active","is_hidden"=>false]);
$reasoner = SeoAiModel::query()->create(["api_connection_id"=>$conn->id,"category"=>AiModelCategory::DEEPSEEK_REASONER,"raw_model_name"=>"deepseek-reasoner","display_name"=>"deepseek-reasoner","priority"=>20,"status"=>"active","is_hidden"=>false]);
foreach ([$chat,$reasoner] as $m) {
  foreach ([AiModelCapability::TextGenerate->value, AiModelCapability::TextReasoning->value] as $c) {
    AiModelCapabilityRow::query()->create(["api_connection_id"=>$conn->id,"seo_ai_model_id"=>$m->id,"model_key"=>$m->raw_model_name,"capability"=>$c,"source"=>"built_in","enabled"=>true]);
  }
}
$p->reorderModels(2,(int)$conn->id,[(int)$reasoner->id,(int)$chat->id]);
$area = AiModelArea::TextFast;
$enabled = $p->areaEnabledModels(2,$area);
echo "enabled=".count($enabled).PHP_EOL;
$eff = $p->effectiveAreaModels(2,$area);
echo "effective=".count($eff).PHP_EOL;
foreach ($eff as $m) echo " - ".$m->raw_model_name." p=".$p->physicalAreaPriority($m,$area).PHP_EOL;
$resolved = $t->eligibleCandidates(2, AiExecutionProfile::TextFast, new AiRoutingContext(userId: 2));
echo "eligible=".count($resolved).PHP_EOL;
echo json_encode($t->lastEligibilityDiagnostics ?? [], JSON_PRETTY_PRINT), PHP_EOL;
