# Changelog

## [2.21.0](https://github.com/cycle/orm/compare/v2.20.1...v2.21.0) (2027-01-01)


### ⚠ BREAKING CHANGES

* **select:** a generated table alias longer than 63 bytes, including the `_pivot` alias of a many to many relation and the `sq_` alias of a joined hierarchy, is now cut and hashed on every driver. Raw SQL or a `using` option that spells out such an alias must set its own alias with `as`.

### Bug Fixes

* **heap:** erase an entity from every index, not only the first one ([#667](https://github.com/cycle/orm/issues/667)) ([73a8faf](https://github.com/cycle/orm/commit/73a8faf29b875ebd865f41208cadbe493100d054))
* **heap:** stop using a null primary key of an embedded role as an array offset ([#658](https://github.com/cycle/orm/issues/658)) ([b1c950b](https://github.com/cycle/orm/commit/b1c950b2f67fb56d44b2edf672e8ce803d369bb9))
* **psalm:** pass the analysis of Psalm 7.52 ([#659](https://github.com/cycle/orm/issues/659)) ([5311622](https://github.com/cycle/orm/commit/53116223c834ebd3e154ea1b52423f92ba3c4772))
* **psalm:** pass the analysis of Psalm 7.62 ([#668](https://github.com/cycle/orm/issues/668)) ([28f1e81](https://github.com/cycle/orm/commit/28f1e8171398d1b9d518c72a1acb5bc6e37478e8))
* **select:** keep generated table aliases within 63 bytes ([#652](https://github.com/cycle/orm/issues/652)) ([8b1cc8d](https://github.com/cycle/orm/commit/8b1cc8dd2ea071d76a908b6dcf2e20dab279fea9))
* **select:** treat identifiers starting with "(" as expressions in QueryBuilder ([#655](https://github.com/cycle/orm/issues/655)) ([2072b83](https://github.com/cycle/orm/commit/2072b839a713acba62fb5df4536b9fa85ec2e36a))
* **typecast:** cast negative numeric strings to int-backed enums ([#656](https://github.com/cycle/orm/issues/656)) ([c5991fc](https://github.com/cycle/orm/commit/c5991fc327b40de482d3219124580f2b4f8551fe))


### Documentation

* pin the Codecov badge to the 2.x branch ([#664](https://github.com/cycle/orm/issues/664)) ([53ad46e](https://github.com/cycle/orm/commit/53ad46ec5f61610d5f9df6ad7a8349668300e99e))
* **select:** fix the alias examples of with() ([8b1cc8d](https://github.com/cycle/orm/commit/8b1cc8dd2ea071d76a908b6dcf2e20dab279fea9))


### Dependencies

* require cycle/database ^2.25, the first release with the Oracle driver ([ca4fa0f](https://github.com/cycle/orm/commit/ca4fa0f0b983f3a90d0478259bfdf147a0550821))
* require cycle/testing ^1.0 ([8340bba](https://github.com/cycle/orm/commit/8340bba7bfd60a176758b54333574f2aa80c3602))


### Code Refactoring

* **psalm:** mark the data of `make()` as a taint sink ([#660](https://github.com/cycle/orm/issues/660)) ([73f75bd](https://github.com/cycle/orm/commit/73f75bde63cf71a38e348ff0787ff8447290144f))
* type the code that the Psalm baseline covered ([#665](https://github.com/cycle/orm/issues/665)) ([e2f4c89](https://github.com/cycle/orm/commit/e2f4c8903e1c0b602d3a4272c8ef879fdf243cc2))

## [2.20.1](https://github.com/cycle/orm/compare/v2.20.0...v2.20.1) (2026-12-21)


### Bug Fixes

* **factory:** resolve a registered collection interface directly ([#645](https://github.com/cycle/orm/issues/645)) ([323a3ae](https://github.com/cycle/orm/commit/323a3ae1a3cc54268cdf8d3eed6455477013c89f))
* **mapper:** hydrate readonly fields and report failed property writes ([#644](https://github.com/cycle/orm/issues/644)) ([bb08b5d](https://github.com/cycle/orm/commit/bb08b5d44912275dfdda9a5d9a885cd6c10dadca))


### Dependencies

* raise StructArmed to 0.24 and buggregator/trap to 1.29 ([#648](https://github.com/cycle/orm/issues/648)) ([6cda74f](https://github.com/cycle/orm/commit/6cda74f79efdc65f6cfba2ad6d5a99af0fda042e))


### Code Refactoring

* **psalm:** write the generic arguments Psalm 7.46 requires ([#649](https://github.com/cycle/orm/issues/649)) ([a5af554](https://github.com/cycle/orm/commit/a5af554dbf32b1639378f7ae65ab17c791665a0c))

## [2.20.0](https://github.com/cycle/orm/compare/v2.19.1...v2.20.0) (2026-12-19)


### ⚠ BREAKING CHANGES

* **relation:** `resolve()` of the `BelongsTo`, `RefersTo` and `HasOne` relations, and of the morphed relations built on them, now returns `?object` instead of `object|iterable|null`. A subclass that overrides `resolve()` with the wider type must narrow it, otherwise PHP stops with a fatal error.
* **heap:** `Heap::find()` and `ORM::get()` no longer search speculatively. Without an index for the whole scope, the heap guessed the entity by a part of it and ignored the other values, so a wrong entity could be returned. Now every value of the scope must match. To find an entity by its key, pass only the key.

### Features

* **heap:** free linked entities on heap clean and destroy an ORM explicitly ([#637](https://github.com/cycle/orm/issues/637)) ([dcec0bf](https://github.com/cycle/orm/commit/dcec0bf26da4a005a5b863c707b802010b1e67f5))
* **mapper:** dispose of entities through `DisposingMapperInterface` ([dcec0bf](https://github.com/cycle/orm/commit/dcec0bf26da4a005a5b863c707b802010b1e67f5))
* **relation:** take lazy to-one relations from the heap when an entity is made ([#626](https://github.com/cycle/orm/issues/626)) ([b4ef03a](https://github.com/cycle/orm/commit/b4ef03a89668749f85cbc593c5f4ec26f16e5523))


### Bug Fixes

* **collection:** keep the pivots of a storage in its own context when a subclass overrides `getContext()` ([d0f05c1](https://github.com/cycle/orm/commit/d0f05c18ab7826fd1ded8f9af27effd1af2825fe))
* **command:** merge store commands only when they write to the same row ([a67cb1b](https://github.com/cycle/orm/commit/a67cb1be7d99db7f4566153b37d0ce47df78f956))
* **command:** skip store commands already merged into the primary ([e5880b5](https://github.com/cycle/orm/commit/e5880b5e5ee8d173511c2bf8be71385fbb6b0f22))
* **heap:** match the whole scope in `Heap::find()` ([#642](https://github.com/cycle/orm/issues/642)) ([f2f6e17](https://github.com/cycle/orm/commit/f2f6e17f685ab3f2cfd7b5d6bf6aa9e31819532b))
* **psalm:** pass static analysis on Psalm 7.42 ([#639](https://github.com/cycle/orm/issues/639)) ([69f835d](https://github.com/cycle/orm/commit/69f835d97ac3d82cf608ed14731be1579e2b6e29))
* **psalm:** resolve loose comparisons reported by Psalm 7.44 ([e94ab79](https://github.com/cycle/orm/commit/e94ab792a5cce0884004b833d7751a77e3d2ab9f))
* **relation:** keep a loaded HasOne child and compare reference scopes by key value ([#636](https://github.com/cycle/orm/issues/636)) ([f559317](https://github.com/cycle/orm/commit/f559317f2cc5ecd50ea0e2d7989633cacdf0f30c))
* **schema:** keep inherited roles and entity classes of an exported schema ([#641](https://github.com/cycle/orm/issues/641)) ([f58cad6](https://github.com/cycle/orm/commit/f58cad61d4ae136db2ab97612def5126d70c560d))
* **schema:** return no relations for a role declared without them ([#640](https://github.com/cycle/orm/issues/640)) ([3190672](https://github.com/cycle/orm/commit/3190672b69baeb2aafd067b22515ae539e31a7f0))
* **select:** reuse the pivot alias when loading a joined many-to-many relation ([#633](https://github.com/cycle/orm/issues/633)) ([48333b2](https://github.com/cycle/orm/commit/48333b2e870bf967ab161f82a6febd082f1292ca))
* **typecast:** handle untyped and union parameters in callable rules ([#634](https://github.com/cycle/orm/issues/634)) ([38b03f3](https://github.com/cycle/orm/commit/38b03f3098d6f640017fdcb5979ebabbd7e698e9))


### Performance Improvements

* **heap:** keep the solid copy of a value only when it differs ([#623](https://github.com/cycle/orm/issues/623)) ([9411f88](https://github.com/cycle/orm/commit/9411f88a47b6c1a33a7ea87ad146e99604a28c09))
* **many-to-many:** build the pivot context of a loaded relation on first use ([#625](https://github.com/cycle/orm/issues/625)) ([d0f05c1](https://github.com/cycle/orm/commit/d0f05c18ab7826fd1ded8f9af27effd1af2825fe))
* **many-to-many:** find the unlinked elements through a set of object ids ([d0f05c1](https://github.com/cycle/orm/commit/d0f05c18ab7826fd1ded8f9af27effd1af2825fe))
* **many-to-many:** walk the elements of a pivoted storage without an iterator ([#631](https://github.com/cycle/orm/issues/631)) ([4bf60a3](https://github.com/cycle/orm/commit/4bf60a3e55c205ffb26dfa0418fceea119516559))
* **parser:** unlink the node tree once its result is taken ([#627](https://github.com/cycle/orm/issues/627)) ([92d22a7](https://github.com/cycle/orm/commit/92d22a7eda7003f5775ac0cf49e3b70b65fd68e9))
* **select:** cast the rows of `fetchData()` in place ([36106a9](https://github.com/cycle/orm/commit/36106a9323605476c44e26878a94d6154b641794))
* **select:** drop each row of `fetchAll()` once its entity is made ([#624](https://github.com/cycle/orm/issues/624)) ([0134861](https://github.com/cycle/orm/commit/013486195305035de2788f07662f5b7ccb5df745))
* **select:** drop each row of `fetchData()` once it is cast ([f38accf](https://github.com/cycle/orm/commit/f38accf111eff02036269dab8a51cfb69d8b8871))


### Code Refactoring

* **heap:** type the result of `Node::convertToSolid()` by its input ([9411f88](https://github.com/cycle/orm/commit/9411f88a47b6c1a33a7ea87ad146e99604a28c09))
* **parser:** key the parsed rows by `non-empty-string` ([5ce30d7](https://github.com/cycle/orm/commit/5ce30d7ee04be0e8da6562be1c3cc3d20d956c56))
* **select:** type loader nodes with a template parameter ([1a6eacc](https://github.com/cycle/orm/commit/1a6eacc08981c6ccdd4bedb8648cebf25c2a276b))

## [2.19.1](https://github.com/cycle/orm/compare/v2.19.0...v2.19.1) (2026-12-01)


### Bug Fixes

* **proxy:** handle non-proxy objects in ClasslessProxyFactory::entityToArray() ([#613](https://github.com/cycle/orm/issues/613)) ([38ad4dd](https://github.com/cycle/orm/commit/38ad4dda3a18048b1cf7aed1ecc8c1a3c2f08148))
* **psalm:** pass static analysis on Psalm 7.24 ([#616](https://github.com/cycle/orm/issues/616)) ([79ffa9f](https://github.com/cycle/orm/commit/79ffa9fdfe950a9edc9d5ad9888eff73d33eddfc))


### Performance Improvements

* **entity-factory:** skip typecasting and hydrating an entity already in the heap ([#619](https://github.com/cycle/orm/issues/619)) ([5a36837](https://github.com/cycle/orm/commit/5a36837a37a8ef8d199cccd4d316b646efa30d8d))
* **heap:** look up a missing entity without throwing an exception ([#615](https://github.com/cycle/orm/issues/615)) ([f35e2d6](https://github.com/cycle/orm/commit/f35e2d613424c7ec879214cfbdeea77355ecd98b))
* **select:** build the primary key condition of `findByPK()` directly ([#622](https://github.com/cycle/orm/issues/622)) ([1223db6](https://github.com/cycle/orm/commit/1223db6edaaa43c9474336b7901685d29615fbba))
* **transaction:** resolve the mapper of new entities once per class ([#618](https://github.com/cycle/orm/issues/618)) ([1de3622](https://github.com/cycle/orm/commit/1de362289448dd81be74b2341c8003ac2bdfd3de))
* **typecast:** reuse the driver timezone for datetime values ([#617](https://github.com/cycle/orm/issues/617)) ([6cc2d43](https://github.com/cycle/orm/commit/6cc2d43d582b106f950ebb46765b97090ddebbf2))


### Documentation

* list every Cycle package in the README ([#610](https://github.com/cycle/orm/issues/610)) ([245b29b](https://github.com/cycle/orm/commit/245b29b2dc5d71734cf13edfd20f0a2d2103aedc))

## [2.19.0](https://github.com/cycle/orm/compare/v2.18.1...v2.19.0) (2026-11-21)


### Features

* require PHP 8.2 and polish the tooling ([#583](https://github.com/cycle/orm/issues/583)) ([13c204d](https://github.com/cycle/orm/commit/13c204de847bba7aed3a5ddc4da144246263fee1))


### Bug Fixes

* **parser:** give Psalm 7.12 the array types of the parser data trees ([#591](https://github.com/cycle/orm/issues/591)) ([7c5558a](https://github.com/cycle/orm/commit/7c5558a780e721047fd25a531dea57d107b40e73))


### Documentation

* add the mutation testing badge ([1ec0549](https://github.com/cycle/orm/commit/1ec0549df0a1dc9d3ee1e807e9071e141b32bdcf))
* correct the active-record feature link ([#580](https://github.com/cycle/orm/issues/580)) ([d546fcf](https://github.com/cycle/orm/commit/d546fcf5e31cf09279b29caf2c7de896242e346b))
* describe the agent skill in README ([#587](https://github.com/cycle/orm/issues/587)) ([e5d05cd](https://github.com/cycle/orm/commit/e5d05cd283b3cbbe57de9c3b19da6700cca5ae1c))
* move the Discord badge to the first row ([#586](https://github.com/cycle/orm/issues/586)) ([29faa2e](https://github.com/cycle/orm/commit/29faa2ef2e4664f919ac12ebd6e57754a9a57939))
* restructure the README ([#585](https://github.com/cycle/orm/issues/585)) ([a2b1212](https://github.com/cycle/orm/commit/a2b1212bf9a30b945a9182722f43118df40f7b05))


### Dependencies

* raise the minimum versions of the cycle packages ([#609](https://github.com/cycle/orm/issues/609)) ([5429ae5](https://github.com/cycle/orm/commit/5429ae5f1dc68fe9f3c055f69c2db5f2cc8e54f4))

## CHANGELOG

v2.7.1 (13.02.2024)
--------------------
- Fix inserting order in regular cases by @roxblnfk and @gam6itko (#381)

v2.7.0 (08.02.2024)
--------------------
- Add Generated Fields option into ORM Schema by @roxblnfk (#462)

v2.6.1 (04.01.2024)
--------------------
- Fix compatibility with PHP 8.3 by @msmakouz (#454)

- v2.6.0 (22.12.2023)
--------------------
- Add support for `loophp/collection` v7 by @msmakouz (#448)
- Fix wrong adding table prefix on joins by @msmakouz (#447)

v2.5.0 (27.11.2023)
--------------------
- Expose JSON methods in the Select query builder by @msmakouz (#445)
- Add NullHeap by @roxblnfk (#441)

v2.4.0 (05.10.2023)
--------------------
- Add support uninitialized collections in entities by @roxblnfk (#431)
- Allow `doctrine/instantiator` 2.x by @msmakouz (#438)
- Improve relations hydration for non-proxy entities. Now it more lazy. By @msmakouz (#429)

v2.3.4 (31.07.2023)
--------------------
- Fix fields uncasting in the ManyToMany relation by @roxblnfk, thanks @gam6itko (#427, #428)
- Fix resolving of a not loaded parent in the relation RefersTo by @roxblnfk, thanks @msmakouz and snafets (#414)
- Fix belongs to relation when parent is changed using parent id by @roxblnfk, thanks @roquie (#346, #432)

v2.3.3 (21.07.2023)
--------------------
- Fix loading for Embedded entities when parent is null by @gam6itko and @roxblnfk (#422, #423)
- Fix: remove extra joins from JTI and eager relations when ManyToMany is resolved. By @msmakouz and @roxblnfk (#418)
- Fix the Unit of Work persistState() method in a sequenced call. By @msmakouz and @roxblnfk (#424, #426)
- Fix ManyToMany lazy loading when value object are used as keys. By @msmakouz and @roxblnfk (#318, #420)

v2.3.2 (20.06.2023)
--------------------
- Fix proxy-mapper hydration mechanism: public relations in a non-proxy-entity are hydrated like private ones.
  There is a special logic related to `ReferenceInterface` hydrating. By @roxblnfk (#417)
- Add the method `forUpdate` in the `Select` phpdoc. By @msmakouz (#413)

v2.3.1 (01.05.2023)
--------------------
- Fix typecasting in relations when JTI entities are loaded by @roxblnfk (#408, #409)

v2.3.0 (03.04.2023)
--------------------
- Update `where()` and `orderBy()` behavior in the JTI case. It possible to pass parent field name. By @roxblnfk (#405)
- `Select::wherePK()` is now more strict. Use entity field name instead of table columns.
- Fix method naming: `AbstractLoader::loadIerarchy()` deprecated and renamed to `::loadHierarchy()`.
- Class `\Cycle\ORM\Parser\Typecast` is now not internal by @thenotsoft (#395)
- Update test case generator script. Now it possible to set case name like "Issue777" and a template folder that
  different from the default `CaseTemplate` by @gam6itko (#389)

v2.2.2 (08.02.2023)
--------------------
- Fix compatibility with PHP 8.2 (AllowDynamicProperties) by @roxblnfk (#394)
- Add tests with using for microseconds in a datetime fields by @BelaRyc and @msmakouz (#383)

v2.2.1 (01.12.2022)
--------------------
- Fix `EM::persistState()` that inserted the same entity twice by @roxblnfk (#368)
- Fix bug on saving of replaced pivoted collection by @BelaRyc (#382)
- Fix `cascade` mode in BelongsTo relation by @roxblnfk and @msmakouz (#347, #374)
- Fix storing od embedded entities in a JTI by @butschster (#379)
- Add tests case template by @roxblnfk and @kastahov (#372, #377)
  - [How to make an issue with test case](https://cycle-orm.dev/docs/issue-test-case)
- Add a previous exception in TransactionException on throwing by @Eugentis (#367)
- Add annotation `@readonly` for `Repository::$select` by @roxblnfk (#369)

v2.2.0 (05.07.2022)
--------------------
- Add supporting for [`loophp/collection`](https://github.com/loophp/collection) by @drupol (#344)
- Add supporting for PHP 8.1 Enum in the default typecast handler `Cycle\ORM\Parser\Typecast` by @roxblnfk (#352)
- Improve `template` annotations in `Cycle\ORM\Select\Repository` and `Cycle\ORM\Select` classes by @roxblnfk (#351)
- Classes `Cycle\ORM\Transaction\UnitOfWork` and `Cycle\ORM\Transaction\Runner` are now not internal by @roxblnfk (#353)

v2.1.1 (05.06.2022)
--------------------
- Remove `$config` property overriding in the `RelationConfig` by @msmakouz (#343)
- Fix bug on ManyToMany resolving by @roxblnfk (#345)

v2.1.0 (03.03.2022)
--------------------
- Remove `final` from the `Select` class by @msmakouz (#327)
- Fix keys comparing in the BelongsTo relation by @msmakouz (#326)
- Add Psalm `@template` annotations to RepositoryInterface by @roxblnfk

v2.0.2 (27.01.2022)
--------------------
- Fix a Tuple updating in the Pool by @roxblnfk (#319)

v2.0.1 (20.01.2022)
--------------------
-  Fix protected relation fields hydration on eager loading @roxblnfk (#314)

v2.0.0 (22.12.2021)
--------------------
- Minimal PHP version is 8.0
- Composited keys
- 'Joined Table Inheritance' and 'Single Table Inheritance'
- Added ProxyMapper (`Cycle\Orm\Mapper\Mapper`)
- Supporting for arrays/Doctrine/Laravel or custom collections in HasMany adn ManyToMany relations
- Typecasting moved to Mappers
- Added Typecast handlers with Castable/Uncastable interfaces
- Added Entity Manager and Unit Of Work instead of `Cycle\ORM\Transaction`
- A lot of Interfaces are changed

v1.8.0 (04.11.2021)
--------------------
- Added `ORM::with`. Other `ORM::with*` methods marked as deprecated @msmakouz (#257)
- Better compatibility between `ConstrainInterface` and `ScopeInterface` @roxblnfk (#271)

v1.7.1 (04.11.2021)
--------------------
- Fixed `Node::getChanges()` when a key in `$current` argument is undefined @msmakouz (#238)

v1.7.0 (02.11.2021)
--------------------
- Update the Node data comparison mechanism @msmakouz (#235)
- Fix Entity data comparison with objects in fields @msmakouz (#234)
- Add ability for relations to independently determine related value changing @hustlahusky (#227)

v1.6.1 (13.10.2021)
--------------------
- Prevent repeating entity hydration in the 'has many' relation

v1.6.0 (08.09.2021)
--------------------
- Added Scope classes and deprecations for Constrain classes @roxblnfk (#209)

v1.5.1 (06.08.2021)
--------------------
- Hotfix: missing type casting to string for primary key @roquie (#204)

v1.5.0 (01.07.2021)
--------------------
- Hotfix: fixed type assertions for mapped criteria keys @dimarkov-git (#187)
- Hotfix: inner keys naming in morphed relations @hustlahusky (#192)
- Refactor: prevent repeating entity hydration in the Many to Many relations @hustlahusky (#188)
- Added deprecation for `SchemaInterface::CONSTRAIN`. Use `SchemaInterface::SCOPE` instead @roxblnfk (#194)

v1.4.2 (12.05.2021)
--------------------
- Hotfix: PK changes not tracked (#179)
- Better heap sync (#180)

v1.4.1 (02.04.2021)
--------------------
- Fix inserting empty entities by @roxblnfk (#175)

v1.4.0 (31.03.2021)
--------------------
- Added support of Doctrine/Annotations v2 by @roxblnfk
- Bugfix: prevent merge nodes with same roles when initializing pivot entity by @hustlahusky
- Bugfix: RefersTo and BelongTo relations innerKey naming error by @roxblnfk
- Added 'orderBy' option for relations by @roxblnfk
- Fixed ID mapping column is set and differs from the field name by @roxblnfk

v1.3.3 (04.02.2021)
--------------------
- fixed issue with redundant UPDATE when updating entity state in cyclic relations (related to TimestampedMapper)
- fixed issue causing typed (7.4+) entities to fail in cycling many to many relations
- entity re-load refreshes the entity state and relations instead of keeping the original entity
- minor optimizations in many to many relations
- added PHP8 test pipelines

v1.3.2 (04.02.2021)
--------------------
- fixes hydration of typed properties by bumping laminas hydrator to v4 by @roxblnfk

v1.3.1 (24.12.2020)
--------------------
- bugfix: column mapping for embedded entities now excludes custom properties by @thenotsoft

v1.3.0 (23.12.2020)
--------------------
- added PHP8 support

v1.2.17 (04.12.2020)
--------------------
- allows LEFT JOIN for ManyToMany loader

v1.2.16 (27.11.2020)
--------------------
- added the ability to use objects as Heap keys by @thenotsoft

v1.2.15 (02.11.2020)
--------------------
- fixes loss of pivot context on pivoted collection clone

v1.2.14 (30.10.2020)
--------------------
- improved UUID serialization in Heap by @thenotsoft

v1.2.13 (23.10.2020)
--------------------
- [bugfix] fixes cascade POSTLOAD relations in pivoted chains of ManyToMany relation

v1.2.12 (30.07.2020)
--------------------
- [bugfix] fixes typo in eager loading

v1.2.11 (22.07.2020)
--------------------
- [bugfix] incorrect update sequence for nullable numeric values

v1.2.10 (16.07.2020)
--------------------
- [bugfix] causing incorrect command order while updating transitive key for RefersTo relation

v1.2.9 (24.06.2020)
--------------------
- fixed bug causing ORM to disable relation graph pointing to Promises in related entities
- more promise related tests
- adds getTarget to RelationInterface

v1.2.8 (11.05.2020)
--------------------
- fixed compatibility issues with PHPUnit8 (no more warnings)
- [bugfix] MtM relation did not load eager relations when selected via promise #94
- added more MtM tests

v1.2.7 (26.04.2020)
--------------------
- a number of performance optimizations by @pine3ree
- laminas hydrators used directly by @pine3ree

v1.2.6 (07.04.2020)
--------------------
- `zendframework/zend-hydrator` replaced with `laminas/laminas-hydrator`

v1.2.5 (25.03.2020)
--------------------
- do not load embedded object when parent not loaded

v1.2.4 (10.03.2020)
--------------------
- minor performance optimizations
- all collection promises are Selectable
- reverted notNull relation logic by @mishfish

v1.2.3 (07.02.2020)
--------------------
- bumped PHPUnit version to 8
- removed Travis tests
- added GitHub Actions
- suppressed PK introspection on Postgres insert queries

v1.2.2 (29.01.2020)
--------------------
- added the support for custom default sources, repositories and mappers by @mrakolice

v1.2.1 (16.01.2020)
--------------------
- [bugfix] embedded relations data was loaded with parent entity even when not required
- simplified query builder creation within joinable loader
- added support for callable `load` option (where alternative) for all relations
- added support for where in all relations
- code-style changes (optimizations)

v1.2.0 (13.01.2020)
--------------------
- performance optimizations in Node parsers, Select builder, Typecast
- 33% performance improvement (with updated DBAL)

v1.1.18 (20.11.2019)
--------------------
- the limit exception is not thrown on joined singular relations
- Select doc-block improvement (better IDE integration)

v1.1.17 (07.11.2019)
--------------------
- bugfix: invalid target resolution in lazy-loaded many-to-many relations

v1.1.16 (04.11.2019)
--------------------
- Select methods return typehinted as self instead of $this to improve compatibility with PHPStorm

v1.1.15 (02.10.2019)
--------------------
- the minimum PHP version is set as 7.2 as stated in the documentation
- fixed typo THOUGH => THROUGH, old constants marked as deprecated

v1.1.14 (24.09.2019)
--------------------
- added shortcut to specify relation load constrains using `load` option

v1.1.13 (24.09.2019)
--------------------
- cyclic relations initialization only applied to non-resolved entity references
- bugfix: entity columns and relations are no longer altered if entity fetched from database multiple times #33

v1.1.12 (19.09.2019)
--------------------
- joined filters are always called prior to joined loaders
- ability to reference the column of joined relation in loaded relation where condition while using INLOAD
- added constants for relation fetch methods `Select::SINGLE_QUERY` and `Select::OUTER_QUERY`

v1.1.11 (15.09.2019)
--------------------
- added support for Zend/Hydrator 3.0

v1.1.10 (14.09.2019)
--------------------
- Transaction object always empty after `run` method + docs

v1.1.9 (28.08.2019)
--------------------
- added ability to easier query nested relations inside `with`->`where` conditions
- added ability overwrite default loader method when no options are set

v1.1.8 (13.08.2019)
--------------------
- CS: @invisible renamed to @internal

v1.1.7 (16.07.2019)
--------------------
- DatabaseMapper will not generate new PK if value has been set by user

v1.1.6 (02.07.2019)
--------------------
- minor CS (is_null => === null, !empty => === type)
- ORM->get() and Heap->find() can now accept multiple kv pairs (search is still done using first pair) for future composite key support

v1.1.5 (24.06.2019)
--------------------
- first public release with documentation
