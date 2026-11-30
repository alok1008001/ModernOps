<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Routes;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class RequestResponseAnalyzer
{
    private NodeFinder $finder;

    private const REQUEST_METHODS = [
        'input' => 'input',
        'query' => 'query',
        'post' => 'body',
        'file' => 'file',
        'header' => 'header',
        'cookie' => 'cookie',
        'getpost' => 'body',
        'getget' => 'query',
        'getvar' => 'input',
        'getfile' => 'file',
        'getjson' => 'json_body',
        'getrawinput' => 'raw_body',
    ];

    private const SUPERGLOBALS = [
        '_GET' => 'query',
        '_POST' => 'body',
        '_FILES' => 'file',
        '_COOKIE' => 'cookie',
        '_REQUEST' => 'input',
    ];

    public function __construct()
    {
        $this->finder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $contracts = [];

        $classes = $this->finder->findInstanceOf(
            $ast,
            Node\Stmt\Class_::class
        );

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $className = isset($class->namespacedName)
                ? $class->namespacedName->toString()
                : $class->name->toString();

            foreach ($class->getMethods() as $method) {
                if ($method->stmts === null) {
                    continue;
                }

                $contract = $this->analyzeMethod(
                    $method,
                    $className,
                    $file
                );

                if (
                    $contract['inputs'] !== [] ||
                    $contract['validation'] !== [] ||
                    $contract['responses'] !== []
                ) {
                    $contracts[] = $contract;
                }
            }
        }

        $summary = [
            'total_contracts' => count($contracts),
            'request_inputs' => 0,
            'validation_fields' => 0,
            'response_candidates' => 0,
            'json_responses' => 0,
            'redirects' => 0,
            'views' => 0,
        ];

        foreach ($contracts as $contract) {
            $summary['request_inputs'] +=
                count($contract['inputs']);

            $summary['validation_fields'] +=
                count($contract['validation']);

            $summary['response_candidates'] +=
                count($contract['responses']);

            foreach ($contract['responses'] as $response) {
                $key = match ($response['type']) {
                    'json' => 'json_responses',
                    'redirect' => 'redirects',
                    'view' => 'views',
                    default => null,
                };

                if ($key !== null) {
                    $summary[$key]++;
                }
            }
        }

        return [
            'summary' => $summary,
            'contracts' => $contracts,
            'limitations' => [
                'Static request and response candidates only.',
                'Dynamic fields may remain unresolved.',
                'External FormRequest classes are not resolved.',
                'Runtime response schemas are not verified.',
                'Control flow is not evaluated.',
            ],
        ];
    }

    private function analyzeMethod(
        Node\Stmt\ClassMethod $method,
        string $className,
        string $file
    ): array {
        $inputs = [];
        $validation = [];
        $responses = [];

        $nodes = $this->finder->find(
            $method->stmts ?? [],
            static fn(Node $node): bool =>
                $node instanceof Node\Expr\MethodCall ||
                $node instanceof Node\Expr\FuncCall ||
                $node instanceof Node\Expr\ArrayDimFetch
        );

        foreach ($nodes as $node) {
            if ($node instanceof Node\Expr\ArrayDimFetch) {
                $input = $this->analyzeSuperglobal(
                    $node,
                    $file
                );

                if ($input !== null) {
                    $inputs[] = $input;
                }

                continue;
            }

            if ($node->isFirstClassCallable()) {
                continue;
            }

            $arguments = $node->getArgs();

            if (!$this->validArguments($arguments)) {
                continue;
            }

            if ($node instanceof Node\Expr\MethodCall) {
                if (!$node->name instanceof Node\Identifier) {
                    continue;
                }

                $name = strtolower(
                    $node->name->toString()
                );

                if ($this->isRequestReceiver($node->var)) {
                    if (isset(self::REQUEST_METHODS[$name])) {
                        $inputs[] = [
                            'field' => $this->literalString(
                                $arguments[0]->value ?? null
                            ),

                            'source' =>
                                self::REQUEST_METHODS[$name],

                            'accessor' => $name,

                            'confidence' => 'medium',

                            'evidence' => $this->evidence(
                                $node,
                                $file,
                                'ast_request_input_candidate'
                            ),
                        ];
                    }

                    if ($name === 'validate') {
                        $validation = array_merge(
                            $validation,
                            $this->readValidation(
                                $arguments[0]->value ?? null,
                                $file
                            )
                        );
                    }
                }

                if (
                    $name === 'validate' &&
                    $this->isThis($node->var)
                ) {
                    $validation = array_merge(
                        $validation,
                        $this->readValidation(
                            $arguments[0]->value ?? null,
                            $file
                        )
                    );
                }

                $response = $this->analyzeMethodResponse(
                    $node,
                    $file
                );

                if ($response !== null) {
                    $responses[] = $response;
                }
            }

            if ($node instanceof Node\Expr\FuncCall) {
                $response = $this->analyzeFunctionResponse(
                    $node,
                    $file
                );

                if ($response !== null) {
                    $responses[] = $response;
                }
            }
        }

        return [
            'controller' => $className,

            'method' => $method->name->toString(),

            'visibility' => $method->isPublic()
                ? 'public'
                : ($method->isProtected()
                    ? 'protected'
                    : 'private'),

            'inputs' => $inputs,

            'validation' => $validation,

            'responses' => $responses,

            'runtime_confirmed' => false,

            'evidence' => $this->evidence(
                $method,
                $file,
                'ast_method_contract'
            ),
        ];
    }

    private function analyzeSuperglobal(
        Node\Expr\ArrayDimFetch $node,
        string $file
    ): ?array {
        if (
            !$node->var instanceof Node\Expr\Variable ||
            !is_string($node->var->name)
        ) {
            return null;
        }

        $name = $node->var->name;

        if (!isset(self::SUPERGLOBALS[$name])) {
            return null;
        }

        return [
            'field' => $this->literalString($node->dim),

            'source' => self::SUPERGLOBALS[$name],

            'accessor' => '$' . $name,

            'confidence' => 'medium',

            'evidence' => $this->evidence(
                $node,
                $file,
                'ast_superglobal_input_candidate'
            ),
        ];
    }

    private function readValidation(
        ?Node $node,
        string $file
    ): array {
        if (!$node instanceof Node\Expr\Array_) {
            return [];
        }

        $fields = [];

        foreach ($node->items as $item) {
            if (
                $item === null ||
                $item->unpack ||
                !$item->key instanceof Node\Scalar\String_
            ) {
                continue;
            }

            $rules = [];
            $unresolved = false;

            if ($item->value instanceof Node\Scalar\String_) {
                $rules = explode('|', $item->value->value);
            } elseif ($item->value instanceof Node\Expr\Array_) {
                foreach ($item->value->items as $rule) {
                    if (
                        $rule !== null &&
                        !$rule->unpack &&
                        $rule->key === null &&
                        $rule->value instanceof Node\Scalar\String_
                    ) {
                        $rules[] = $rule->value->value;
                    } else {
                        $unresolved = true;
                    }
                }
            } else {
                $unresolved = true;
            }

            $rules = array_values(array_filter(
                array_map('trim', $rules),
                static fn(string $rule): bool =>
                    $rule !== ''
            ));

            $fields[] = [
                'field' => $item->key->value,

                'rules' => $rules,

                'required_rule_detected' =>
                    in_array('required', $rules, true),

                'nullable_rule_detected' =>
                    in_array('nullable', $rules, true),

                'unresolved_rules' => $unresolved,

                'confidence' => 'medium',

                'evidence' => $this->evidence(
                    $item,
                    $file,
                    'ast_validation_rule_candidate'
                ),
            ];
        }

        return $fields;
    }

    private function analyzeMethodResponse(
        Node\Expr\MethodCall $node,
        string $file
    ): ?array {
        if (!$node->name instanceof Node\Identifier) {
            return null;
        }

        $name = strtolower($node->name->toString());

        $arguments = $node->getArgs();

        // Laravel response()->json(...)
        if (
            $name === 'json' &&
            $this->isFunction($node->var, 'response')
        ) {
            return $this->buildResponse(
                'json',
                $this->statusCode(
                    $arguments[1]->value ?? null,
                    200
                ),
                $arguments[0]->value ?? null,
                null,
                $node,
                $file
            );
        }

        // CodeIgniter $this->response->setJSON(...)
        // Also supports ->setStatusCode(...)->setJSON(...)
        if (
            $name === 'setjson' &&
            $this->isResponseReceiver($node->var)
        ) {
            return $this->buildResponse(
                'json',
                $this->findStatusCode($node->var),
                $arguments[0]->value ?? null,
                null,
                $node,
                $file
            );
        }

        // CodeIgniter ResponseTrait style.
        if (
            $name === 'respond' &&
            $this->isThis($node->var)
        ) {
            return $this->buildResponse(
                'json',
                $this->statusCode(
                    $arguments[1]->value ?? null,
                    200
                ),
                $arguments[0]->value ?? null,
                null,
                $node,
                $file
            );
        }

        // redirect()->to('/login')
        if (
            $name === 'to' &&
            $this->isFunction($node->var, 'redirect')
        ) {
            return $this->buildResponse(
                'redirect',
                null,
                null,
                $this->literalString(
                    $arguments[0]->value ?? null
                ),
                $node,
                $file
            );
        }

        return null;
    }

    private function analyzeFunctionResponse(
        Node\Expr\FuncCall $node,
        string $file
    ): ?array {
        $arguments = $node->getArgs();

        if ($this->isFunction($node, 'view')) {
            return $this->buildResponse(
                'view',
                null,
                $arguments[1]->value ?? null,
                $this->literalString(
                    $arguments[0]->value ?? null
                ),
                $node,
                $file
            );
        }

        if (
            $this->isFunction($node, 'redirect') &&
            isset($arguments[0])
        ) {
            return $this->buildResponse(
                'redirect',
                null,
                null,
                $this->literalString(
                    $arguments[0]->value
                ),
                $node,
                $file
            );
        }

        return null;
    }

    private function buildResponse(
        string $type,
        ?int $status,
        ?Node $payload,
        ?string $target,
        Node $node,
        string $file
    ): array {
        $fields = [];

        if ($payload instanceof Node\Expr\Array_) {
            foreach ($payload->items as $item) {
                if (
                    $item !== null &&
                    !$item->unpack &&
                    $item->key instanceof Node\Scalar\String_
                ) {
                    $fields[] = [
                        'name' => $item->key->value,
                        'value_type' => $this->valueType(
                            $item->value
                        ),
                    ];
                }
            }
        }

        return [
            'type' => $type,

            'status_code' => $status,

            'target' => $target,

            'payload_fields' => $fields,

            'payload_type' => $this->valueType($payload),

            'confidence' => 'medium',

            'runtime_confirmed' => false,

            'evidence' => $this->evidence(
                $node,
                $file,
                'ast_response_candidate'
            ),
        ];
    }

    private function valueType(?Node $node): string
    {
        return match (true) {
            $node === null => 'unspecified',
            $node instanceof Node\Scalar\String_ => 'string',
            $node instanceof Node\Scalar\Int_ => 'integer',
            $node instanceof Node\Scalar\Float_ => 'number',
            $node instanceof Node\Expr\Array_ => 'array',

            $node instanceof Node\Expr\ConstFetch &&
                in_array(
                    strtolower($node->name->toString()),
                    ['true', 'false'],
                    true
                ) => 'boolean',

            $node instanceof Node\Expr\ConstFetch &&
                strtolower($node->name->toString())
                    === 'null' => 'null',

            default => 'unknown',
        };
    }

    private function isRequestReceiver(
        Node\Expr $node
    ): bool {
        if ($node instanceof Node\Expr\Variable) {
            return $node->name === 'request';
        }

        return $this->isThisProperty(
            $node,
            'request'
        ) || $this->isThisProperty(
            $node,
            'input'
        );
    }

    private function isResponseReceiver(
        Node\Expr $node
    ): bool {
        for ($depth = 0; $depth < 32; $depth++) {
            if ($this->isThisProperty($node, 'response')) {
                return true;
            }

            if (!$node instanceof Node\Expr\MethodCall) {
                return false;
            }

            $node = $node->var;
        }

        return false;
    }

    private function findStatusCode(
        Node\Expr $node
    ): ?int {
        for ($depth = 0; $depth < 32; $depth++) {
            if (!$node instanceof Node\Expr\MethodCall) {
                break;
            }

            if (
                $node->name instanceof Node\Identifier &&
                strtolower($node->name->toString())
                    === 'setstatuscode' &&
                !$node->isFirstClassCallable()
            ) {
                $arguments = $node->getArgs();

                if (!$this->validArguments($arguments)) {
                    return null;
                }

                return $this->statusCode(
                    $arguments[0]->value ?? null,
                    null
                );
            }

            $node = $node->var;
        }

        return null;
    }

    private function statusCode(
        ?Node $node,
        ?int $default
    ): ?int {
        if ($node === null) {
            return $default;
        }

        if (
            $node instanceof Node\Scalar\Int_ &&
            $node->value >= 100 &&
            $node->value <= 599
        ) {
            return $node->value;
        }

        return null;
    }

    private function isThis(Node\Expr $node): bool
    {
        return $node instanceof Node\Expr\Variable &&
            $node->name === 'this';
    }

    private function isThisProperty(
        Node\Expr $node,
        string $property
    ): bool {
        return
            $node instanceof Node\Expr\PropertyFetch &&
            $this->isThis($node->var) &&
            $node->name instanceof Node\Identifier &&
            strtolower($node->name->toString())
                === $property;
    }

    private function isFunction(
        Node\Expr $node,
        string $name
    ): bool {
        if (
            !$node instanceof Node\Expr\FuncCall ||
            !$node->name instanceof Node\Name ||
            $node->isFirstClassCallable()
        ) {
            return false;
        }

        $resolved = strtolower(
            ltrim($node->name->toString(), '\\')
        );

        return $resolved === strtolower($name);
    }

    private function literalString(?Node $node): ?string
    {
        if (!$node instanceof Node\Scalar\String_) {
            return null;
        }

        if (
            strlen($node->value) > 2048 ||
            preg_match(
                '/[\x00-\x1F\x7F]/',
                $node->value
            ) === 1
        ) {
            return null;
        }

        return $node->value;
    }

    private function validArguments(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            if (
                $argument->unpack ||
                $argument->name !== null
            ) {
                return false;
            }
        }

        return true;
    }

    private function evidence(
        Node $node,
        string $file,
        string $method
    ): array {
        return [
            'file' => $file,

            'start_line' => $node->getStartLine(),

            'end_line' => $node->getEndLine(),

            'detection_method' => $method,
        ];
    }
}
