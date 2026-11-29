# Psalm internal API

Psalm's public API is everything under `Psalm\` outside `Psalm\Internal\`, minus the classes and members tagged `@internal` (since Psalm 7, the rest is tagged `@api`). Breaking changes to it are versioned through `psalm/psalm-plugin-api`. Internal API changes in any Psalm minor without notice: `ClassLikeStorageProvider::addMore()` gained two required parameters in 7.22, and every run of an older plugin release crashed with an `ArgumentCountError`.

## Why Psalm does not report it

A plain `@internal` makes a symbol internal to the root namespace of the declaring class (`ClassLikeNodeScanner` stores `NamespaceAnalyzer::getNameSpaceRoot()`), and `NamespaceAnalyzer::isWithin()` lets every caller inside that root through. For Psalm that root is `Psalm`, and this plugin lives in `Psalm\LaravelPlugin`, so `InternalClass`, `InternalMethod` and `InternalProperty` never fire on it. The same holds for `Psalm\PhpUnitPlugin` and `Psalm\SymfonyPsalmPlugin`.

Psalm also does not report an `instanceof` check or a type declaration naming an internal class, only instantiation, calls, constant fetches and property fetches.

## The check

`bin/ci/check-psalm-internal-api.sh` copies `src/` and `bin/psalm-laravel` to `.cache/psalm-internal-api/`, renames `Psalm\LaravelPlugin` to a namespace outside `Psalm`, and analyses the copy, where Psalm's internal checks apply. It fails when:

- a symbol shows up that `bin/ci/psalm-internal-api-allowlist.txt` does not list
- a listed symbol is no longer used (delete the line)

It runs in the Psalm workflow. `bin/ci/check-psalm-internal-api.sh --list` prints every internal symbol with its use count.

The allowlist is per symbol, not per call site: a new call to an already listed method passes. That is deliberate, the risk is the size of the API surface the plugin depends on, not the number of calls into it.

## Use the public API

|Instead of|Use|
|---|---|
|`$statementsAnalyzer->node_data->getType($expr)`|`$source->getNodeTypeProvider()->getType($expr)` (`Psalm\StatementsSource`)|
|narrowing to `StatementsAnalyzer` for `getCodebase()`, `getFilePath()`, `getAliases()`, `getFQCLN()`, `getSuppressedIssues()`, ...|the `StatementsSource` / `FileSource` interface method|
|`ProjectAnalyzer::getInstance()->getCodebase()`|the Codebase of the event (`$event->getCodebase()`, `$source->getCodebase()`); `$registration->codebase` (`PluginRegistrationSocket`) in `Plugin::__invoke()`|
|`$codebase->methods->getDeclaringMethodId()`, `getAppearingMethodId()`|`$codebase->getDeclaringMethodId()`, `getAppearingMethodId()`: they return `?string` (`Fqcn::method`, method lowercase)|
|`$codebase->methods->methodExists($codebase, $id, ...)`|`$codebase->methodExists($id, ...)`: it defaults to `is_used: true` (marks the method used), the internal one to `false`|
|`$codebase->methods->getMethodParams($id)`, `getMethodReturnType($codebase, $id, $self)`|`$codebase->getMethodParams($id)` (`array<int, ...>`, not a `list`), `$codebase->getMethodReturnType($id, $self)`|
|`new MethodIdentifier($class, $method)` for a Codebase method|the string `"$class::$method"`|
|`$codebase->scanner->queueClassLikeForScanning()`|`$codebase->queueClassLikeForScanning()`|
|`UnionTypeComparator::isContainedBy()` / `canBeContainedBy()` without a `TypeComparisonResult`|`$codebase->isTypeContainedByType()` / `canTypeBeContainedByType()`|
|`TemplateTypeCollector`|`$union->getTemplateTypes()`|
|`ClassLikeAnalyzer::VISIBILITY_*`|`Internal\Visibility::*`|
|`ClassLikeAnalyzer::getFQCLNFromNameObject()`|the `resolvedName` attribute, then `Type::getFQCLNFromString($name->toCodeString(), $aliases)`|
|`DataFlowNode::getForMethodArgument()`|`$codebase->getTaintArgumentNode()`|

Do not copy an internal algorithm into the plugin to avoid a call (for example the name Psalm gives an anonymous class): a copy that drifts from Psalm fails silently, the call fails loudly.

## What is left, and what Psalm would need

615 uses of 118 symbols remain (from 832 uses of 147 before this inventory). The groups below match the allowlist. Several are not missing API but leaks: public API that already hands plugins an internal type or requires one, so the internal side is de facto public already.

### P1. `@internal` boundary per Composer package

Treat a plain `@internal` as internal to the Composer package declaring it (when the declaring file belongs to an installed package), not only to its root namespace. Code of the same package keeps today's behavior. Then plugins under `Psalm\` get `InternalClass`, `InternalMethod` and `InternalProperty` like any other project, can allow the remaining gaps per symbol in `psalm.xml` (`referencedClass`, `referencedMethod`, `referencedProperty` under each issue's `errorLevel`), and this script can go.

### P2. Class-like storage lookup (209 uses)

`ClassLikeStorageProvider::get()`, `has()`, `getAll()`, `addMore()`; `ClassLikes::getUnAliasedName()`, `getClassConstantType()`.

- `Codebase::getClassLikeStorage(string $fq_classlike_name): ?ClassLikeStorage`: unaliases, null for an unknown class instead of an `InvalidArgumentException` every caller catches
- `Codebase::getClassLikeStorages(): iterable<lowercase-string, ClassLikeStorage>`: every scanned class-like, valid from `AfterCodebasePopulated` on (the plugin discovers models, factories, facades and form requests this way)
- `Codebase::getUnaliasedClassName(string): string` and `Codebase::getClassConstantType(string $class, string $constant): ?Union`
- No API for `addMore()`: it only serves `ClassAliasStorageHandler`, the workaround for alias names read without unaliasing (vimeo/psalm#12517). Psalm fixed that in 7.0.0-rc23, so the handler can go

### P3. Method storage and method ids (143 uses)

`Methods::getStorage()`, `hasStorage()`, `getClassLikeStorageForMethod()`, the `getMethodReturnType()` overload with source and arguments; `MethodIdentifier`.

- Mark `MethodIdentifier` `@api`. Leak: `ClassLikeStorage::$declaring_method_ids`, `$appearing_method_ids` and `$overridden_method_ids` are typed with it, and `Codebase::getOverriddenMethodIds()` returns it
- `Codebase::getMethodStorage(string|MethodIdentifier $method_id): ?MethodStorage`: the storage of the declaring method, null when there is none. Most `getDeclaringMethodId()` calls exist only to feed `Methods::getStorage()`, so they move with it
- `Codebase::getMethodReturnType()` accepting `?StatementsSource $source` and `?list<Arg> $args`, like the internal overload

### P4. Function and file storage (14 uses)

`Functions::functionExists()`, `getStorage()`, `hasStubbedFunction()`, `getFullyQualifiedFunctionNameFromString()`; `FileStorageProvider::get()`, `has()`.

- Leak: `Codebase::getFunctionLikeStorage(StatementsAnalyzer $statements_analyzer, ...)` is public but takes an internal class. Widen it to `StatementsSource`
- `Codebase::functionExists(string $function_id, ?StatementsSource $source = null): bool`
- `Codebase::getFileStorage(string $file_path): ?FileStorage`

### P5. Per-class providers registered at runtime (82 uses)

`$codebase->methods->return_type_provider->registerClosure()` and the params, existence and visibility providers of methods and properties. The provider interfaces take their class list from a static `getClassLikeNames()`, read when the plugin registers, before anything is scanned; the plugin only knows its classes (every model, factory, facade) after `AfterCodebasePopulated`.

- `Codebase::getProviders(): Psalm\Plugin\ProviderRegistry` with one typed method per provider kind, for example `addMethodReturnTypeProvider(string $fq_classlike_name, Closure(MethodReturnTypeProviderEvent): ?Union $provider): void`
- Documented as valid until analysis starts, so forked workers inherit what the main process registered

### P6. Type operations (62 uses)

`TypeExpander::expandUnion()`; `TemplateResult`, `TemplateBound`, `TemplateInferredTypeReplacer`, `ClassTemplateParamCollector`; `UnionTypeComparator` with a `TypeComparisonResult`, `canExpressionTypesBeIdentical()`; `AssertionReconciler::reconcile()`.

- `Codebase::expandType(Union $type, ?string $self_class = null, ?string $static_class = null, ?string $parent_class = null, bool $final = false, bool $expand_templates = false): Union`
- `Codebase::replaceTemplateTypes(Union $type, array<string, array<string, Union>> $bindings): Union`, bindings keyed by template name, then defining class
- `Codebase::getTemplateBindings(TNamedObject $receiver, string $declaring_class): ?array<string, array<string, Union>>`: what `ClassTemplateParamCollector::collect()` computes
- `Codebase::compareTypes(Union $input, Union $container): TypeComparison`, an immutable public result (`isContained`, `isCoerced`, `isCoercedFromMixed`, `needsToStringCast`) instead of the mutable internal `TypeComparisonResult`
- `Codebase::canTypesBeIdentical(Union, Union): bool` and `Codebase::reconcileAssertion(Assertion, Union, StatementsSource): ?Union` (null when the assertion cannot hold)

### P7. Docblock and type string parsing (41 uses)

`CommentAnalyzer::splitDocLine()`, `sanitizeDocblockType()`; `ParsedDocblock`; `TypeTokenizer`, `TypeParser`, `ParseTreeCreator`, `ParseTree\*`.

- Leak: `DocComment::parsePreservingLength()` is `@api` and returns the internal `ParsedDocblock`. Mark its read side (`$tags`, `$combined_tags`, `$description`) `@api`
- `Type::parseDocblockType(string $type, Aliases $aliases, array $template_type_map = []): Union`: tokenizes with the file's imports, as Psalm does for a `@param`
- `DocComment::splitTypeAndName(string $line): ?array{type: string, name: ?string, description: string}` for a `@param`/`@var` line
- The plugin walks the parse tree only to find class names and keywords in a contract type; parsing to a `Union` and walking it with the public `TypeVisitor` may do, so this needs a plugin side look before an API request

### P8. Analysis from inside a hook (40 uses)

`ExpressionAnalyzer::analyze()`, `MethodCallAnalyzer::analyze()`, `CallAnalyzer::checkMethodArgs()`, `StatementsAnalyzer::$node_data`, `Analyzer::get/setMixedCountsForFile()`, `ExpressionIdentifier::getExtendedVarId()`, `NullsafeChainState`, `FunctionLikeAnalyzer::getMethodName()`, `getStorage()`, `DataFlowNode::$id`.

- `StatementsSource::analyzeExpression(Expr $expr, Context $context): ?Union`: speculative, reports nothing and counts nothing toward type coverage. Today the plugin saves and restores the mixed counts around `ExpressionAnalyzer::analyze()` (`ConditionableCallbackParamsHandler`), and swaps `node_data` around a synthetic method call (`ProxyMethodReturnTypeProvider`)
- `Codebase::checkCallArguments(StatementsSource $source, string $method_id, list<Arg> $args, Context $context, CodeLocation $location): bool` for argument checks against another method's signature (`DispatchableHandler`)
- `StatementsSource::getExpressionId(Expr $expr): ?string`: the key of `Context::$vars_in_scope`
- `StatementsSource::getEnclosingFunctionLikeStorage(): ?FunctionLikeStorage` and `isInsideTrait(): bool`
- Leak: `Codebase::getTaintNode()`, `getTaintArgumentNode()` and the other taint helpers return the internal `DataFlowNode`, and the `getTaintNode()` docblock tells plugins to read `$node->id`. Mark `DataFlowNode` (at least `$id`) `@api`

### P9. Run control from the plugin entry point (15 uses)

`ProjectAnalyzer::getInstance()`, `$threads`; `Scanner::addFileToDeepScan()`; `ErrorHandler::runWithExceptionsSuppressed()`.

- `RegistrationInterface::requireSingleProcessAnalysis(string $reason)`: Blade annotate mode needs its collector statics in the process running `AfterAnalysis`
- `Codebase::addFilesToDeepScan(list<string>)`: the Blade shadow files
- a public `ErrorHandler::runWithExceptionsSuppressed()`: the plugin boots Laravel inside Psalm, where Psalm's error to exception promotion turns framework deprecations into crashes
- `ProjectAnalyzer::getInstance()` remains only in static helpers that unit tests call without a Codebase; that is the plugin's to fix

### P10. Building and amending storage (9 uses)

`FunctionLikeStorage::setParams()`, `ClassLikeStorage::$template_extended_offsets`, `Context::__construct()`, `Aliases::__construct()`, `ClassAnalyzer::getAnonymousClassName()`.

- Leak: `Codebase::addReferenceToClass()`, `addReferenceToProperty()`, `addReferenceToFunctionLike()` and `classExists()` take a `?Context` for the calling method, and the plugin API changelog (0.2.0) tells plugins to mark code used by passing a `Context` with a `$calling_method_id`, but `Context::__construct()` is `@internal`. Make it `@api`, or take the calling method id as a string
- `Aliases::__construct()` `@api`: the plugin builds the imports of files it parses itself
- `FunctionLikeStorage::setParams()` `@api`: the plugin builds `MethodStorage` for macros
- `ClassLikeStorage::addTemplateExtends(string $parent_or_trait, list<Union> $type_params)`: Sanctum's `HasApiTokens` gets its token model this way
- `Codebase::getAnonymousClassName(Class_ $node, string $file_path, ?string $namespace): string`
