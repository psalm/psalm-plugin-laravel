<?php declare(strict_types=1);

use \Illuminate\Http\Request;

function input_returns_mixed_by_default(Request $request): mixed
{
  return $request->input('foo', false);
}

function testConditionalReturnTypes(Request $request): void
{
    // input() with no args -> array, with key -> mixed
    $_allInput = $request->input();
                                                                    

    $_singleInput = $request->input('key'); \Psalm\Testing\assertType('array<string, mixed>', $_allInput);
                                                        

    // query() with no args -> array of string|array, with key -> string|array|null
    $_allQuery = $request->query(); \Psalm\Testing\assertType('mixed', $_singleInput);
                                                                                             

    $_singleQuery = $request->query('key'); \Psalm\Testing\assertType('array<string, array<array-key, mixed>|string>', $_allQuery);
                                                                                      

    $_queryWithDefault = $request->query('theme', ''); \Psalm\Testing\assertType('array<array-key, mixed>|string|null', $_singleQuery);
                                                                                      

    // post() with no args -> array of string|array, with key -> string|array|null
    $_allPost = $request->post(); \Psalm\Testing\assertType('array<array-key, mixed>|string', $_queryWithDefault);
                                                                                            

    $_singlePost = $request->post('key'); \Psalm\Testing\assertType('array<string, array<array-key, mixed>|string>', $_allPost);
                                                                                     

    $_postWithDefault = $request->post('name', 'anon'); \Psalm\Testing\assertType('array<array-key, mixed>|string|null', $_singlePost);
                                                                                      \Psalm\Testing\assertType('array<array-key, mixed>|string', $_postWithDefault);
}
?>
