<?php
// Copy to src/config/llm.php and set your AnythingLLM API key.
define('ANYTHINGLLM_API_KEY', 'YOUR_ANYTHINGLLM_API_KEY');
define('ANYTHINGLLM_BASE_URL', 'http://localhost:3001');
define('ANYTHINGLLM_TIMEOUT', 60); // seconds

// Workspace mapping for AI suggest modes
define('ANYTHINGLLM_WORKSPACE_FAST', 'eden-fast');
define('ANYTHINGLLM_WORKSPACE_REASON', 'eden-reason');
define('ANYTHINGLLM_WORKSPACE_DEEP', 'eden-deep');
