# 공개 모듈 테마 기준

이 문서는 마일스톤 34와 GitHub issue #385에서 정리한 공개 화면 테마, 레이아웃, 스킨의 저장 위치와 책임 경계를 설명한다.

외부 package 디렉터리, 외부 manifest, 외부 package asset handler는 사용하지 않는다. 공개 화면의 DOM을 바꾸는 테마는 각 화면을 소유한 core 또는 모듈 내부 디렉터리에 둔다.

## 저장 위치

초기화면과 공개 모듈의 DOM 교체형 테마는 다음 위치를 사용한다.

```text
core/views/theme/{theme_key}/home.php

modules/content/theme/{theme_key}/home.php
modules/content/theme/{theme_key}/group.php
modules/content/theme/{theme_key}/content.php
modules/content/theme/{theme_key}/search.php
modules/content/theme/{theme_key}/ui-kit.php

modules/community/theme/{theme_key}/home.php
modules/community/theme/{theme_key}/group.php
modules/community/theme/{theme_key}/list.php
modules/community/theme/{theme_key}/post.php
modules/community/theme/{theme_key}/form.php
modules/community/theme/{theme_key}/search.php
modules/community/theme/{theme_key}/ui-kit.php


```

모듈 공개 화면의 layout shell과 정적 asset도 같은 theme 디렉터리가 소유한다.

```text
assets/theme/{theme_key}.css
modules/{module_key}/theme/{theme_key}/layout.php
modules/{module_key}/theme/{theme_key}/assets/reset.css
modules/{module_key}/theme/{theme_key}/assets/common.css
modules/{module_key}/theme/{theme_key}/assets/ui-kit-layout.css
modules/{module_key}/theme/{theme_key}/assets/layout.css
modules/{module_key}/theme/{theme_key}/assets/module.css
modules/{module_key}/theme/{theme_key}/assets/theme.css
```

`theme_key`는 lowercase letters, digits, `_`만 사용하는 로컬 key다. 배포판에는 `basic` theme만 포함하며, 기존 `default` 값은 호환을 위해 `basic`으로 해석한다. 선택한 theme이 실제 theme 디렉터리와 필수 view를 제공하지 않으면 공개 렌더링에서 `basic`으로 fallback한다.

## 책임 경계

- `theme_key`: 화면 소유 모듈의 사용자 공개 화면 DOM과 theme별 asset 선택.
- `layout_key`: 공개 화면 shell 선택. header, footer, 메뉴 슬롯, layout shell CSS/JS를 포함한다.
- `skin_key`: 커뮤니티처럼 모듈 내부 기능 단위의 출력 템플릿 선택.

관리자 화면은 이 공개 theme 체계의 적용 대상이 아니다. 관리자 shell과 관리자 theme은 admin 모듈이 별도로 소유한다.

콘텐츠는 v1에서 skin 대상이 아니며 `theme_key`와 `layout_key`로만 공개 화면을 바꾼다. 커뮤니티의 번들 `basic` theme view는 선택된 skin view에 본문 렌더링을 위임한다. 커뮤니티 검색처럼 skin 대상이 아닌 모듈 화면은 번들 `basic` theme이 모듈 fallback view를 정본으로 include한다. 따라서 `skin_key`는 기본 테마 안쪽의 기능 템플릿을 선택하고, 별도로 설치한 theme이 같은 화면의 전체 view를 제공하면 그 theme view가 우선한다. skin 또는 해당 view가 없으면 `basic` skin으로 fallback한다.

## 레이아웃과 asset 순서

선택된 layout provider와 화면 소유 모듈은 서로 다를 수 있다. 예를 들어 커뮤니티 화면이 `content.basic` layout을 선택하면 layout shell과 layout stylesheet는 content provider theme가 소유하고, 게시글 본문 DOM과 module/theme asset은 community theme가 소유한다.

서비스 모듈의 공개 layout context는 화면 소유 모듈을 나타내는 `module_home_url`, `module_label`, `module_menu_label`을 함께 전달한다. 따라서 layout shell의 CSS class, layout script, logo provider key, banner layout slot은 선택된 provider namespace를 유지하되, header에 표시되는 모듈명과 모듈 홈 링크, 메뉴 접근성 label은 현재 화면 소유 모듈 기준으로 렌더링한다.

기본 호출 순서는 다음과 같다.

1. 화면 소유 모듈 theme `assets/reset.css`
2. 화면 소유 모듈 theme `assets/common.css`
3. 선택된 layout provider theme `layout.php`
4. 선택된 layout provider theme `assets/layout.css`
5. 화면 소유 모듈 theme `assets/module.css`
6. 화면 소유 모듈 theme `assets/theme.css`
7. layout provider `assets/layout.js`
8. 화면 소유 모듈 `assets/module.js`

모듈 UI-KIT 화면에서는 같은 theme의 `assets/ui-kit-layout.css`를 추가한다.

## 레이아웃 지원 범위


콘텐츠, 커뮤니티 환경설정의 단일 `layout_key`는 해당 모듈의 필수 공개 화면 전체에 적용된다. 따라서 후보 layout은 그 모듈의 필수 target 전체를 지원해야 한다. 번들 `content.basic`, `community.basic`은 두 공개 모듈 target 전체를 지원하므로 각 모듈 설정에서 다른 모듈 layout도 선택할 수 있다.

현재 화면 target을 지원하지 않는 layout은 공개 렌더링에서 `common.basic`으로 fallback한다. `common.basic`은 terminal fallback이며 다시 다른 layout으로 재귀 fallback하지 않는다.

## 읽기 화면 작성자 프로필 이미지

콘텐츠, 커뮤니티의 기본 읽기 화면은 운영자가 회원 프로필 설정에서 프로필 이미지 항목을 사용하도록 설정한 경우 본문 작성자와 댓글 작성자의 공개 이름 옆에 회원 프로필 이미지를 표시한다. 회원 프로필에 공개할 실제 업로드 이미지가 있으면 해당 이미지를 노출하고, 이미지가 없으면 공개 표시명의 첫 글자를 원형 문자 프로필 이미지로 표시하며 표시명에 따라 같은 색상 팔레트를 안정적으로 사용한다. 탈퇴 또는 익명화 상태의 계정은 업로드 이미지를 공개하지 않고 현재 화면에 노출되는 공개 표시명으로 문자 프로필 이미지를 만든다. 프로필 이미지 항목을 사용하지 않도록 설정하면 업로드 이미지와 문자 fallback을 모두 표시하지 않는다.

회원 환경설정의 `profile_image_size_small`, `profile_image_size_medium`, `profile_image_size_large`는 소·중·대 프로필 이미지 크기를 각각 px 단위로 저장한다. 기본값은 24px·32px·40px이고 각 값은 16~128px 범위에서 `소 ≤ 중 ≤ 대`가 되도록 지정한다. 콘텐츠·커뮤니티의 댓글 작성자는 소, 본문 작성자는 중, 회원 프로필과 회원 상세는 대 크기를 사용하며 업로드 이미지와 문자 fallback에 같은 단계 값을 적용한다. 회원은 이미지 파일 하나만 등록하고 서버도 검증·재인코딩한 파일 하나만 `member/profile-images/YYYY/MM` 경로에 저장한다. 공개 이미지는 `/member/profile-image`에서 제공하고 화면별 크기는 별도 파생 이미지를 만들지 않고 동일한 파일을 표시할 때 조정한다. 기존 `member/avatars` 참조는 업데이트 후에도 이미 저장된 파일을 읽는 경우에만 허용하며 새 업로드에는 사용하지 않는다. 공개 layout header의 글자형 계정 아이콘과 UI-KIT 예시는 읽기 화면 작성자 프로필 이미지가 아니므로 이 설정에 따라 바꾸지 않는다.

댓글 목록의 프로필 이미지는 화면에 표시할 작성자 계정을 묶어서 조회한다. 각 댓글을 렌더링할 때 회원 프로필을 다시 조회하는 방식은 사용하지 않는다. 모듈 theme과 fallback skin은 같은 공개 조건과 작성자 메타데이터 구조를 유지한다.

## 배포 보호

정적 웹 접근은 공개 asset 디렉터리만 허용한다. `modules/{module_key}/theme/{theme_key}/assets/` 아래 CSS/JS/image/font 등 공개 asset은 허용하고, PHP view 파일과 모듈 내부 파일은 직접 열리지 않아야 한다.

Apache 환경은 저장소의 `.htaccess`를 사용한다. nginx 환경은 `docs/deployment/nginx-saanraan.conf` 또는 `docs/deployment/nginx-saanraan-subdirectory.conf`의 module theme asset 허용 규칙을 반영한다.

## 검증

코드 변경 뒤 기본 점검을 실행한다.

```sh
php .tools/bin/check.php
```

공개 theme와 layout 경계를 직접 확인할 때는 다음 정적 검사를 함께 실행한다.

```sh
php .tools/bin/check-skin-theme-ui.php
```

로컬 또는 staging base URL이 있으면 `/content/ui-kit`, `/community/ui-kit`에서 선택 theme와 선택 layout provider 조합이 실제 asset과 DOM marker로 나타나는지 확인한다.

## 기본 콘텐츠와 커뮤니티 홈 표현

콘텐츠 기본 홈은 기존 그룹 순서와 그룹별 최신 콘텐츠 조회 범위를 유지한다. 글이 한 편인 그룹은 두 열에 나란히 배치하고 여러 글을 가진 그룹은 본문 전체 폭을 사용한다. 첫 섹션에 여러 글이 있을 때만 첫 글을 넓은 대표 글로 표현하고 이후 글은 두 열의 목록으로 배치한다. 그룹명이 같아도 서로 다른 그룹을 합치거나 순서를 바꾸지 않는다. 대표 글은 별도 추천 또는 고정 설정이 아니며 조회 결과를 중복 노출하지 않는다. 표지 이미지가 없는 글에는 빈 이미지 자리 표시를 만들지 않는다. 작성자 공개 이름과 프로필 메뉴, 정확한 시각을 가진 상대 시간, 접근 확인은 기존 정책을 따르며 유료 콘텐츠는 별도 열람 확인 페이지를 경유한다.

커뮤니티 기본 홈은 게시판 그룹과 게시판별 최신글을 유지하면서 옅은 UI kit 카드 표면으로 게시판을 묶는다. 제목, 작성자, 작성 시각과 댓글 수의 시각적 위계를 구별하고 댓글 수는 해당 글의 댓글 영역으로 연결한다. 미리보기 본문과 이미지는 기존 공개 범위 및 게시판 설정을 그대로 따른다. 최신댓글에는 작성자, 댓글 내용, 원글 연결을 함께 유지한다. 두 홈 모두 페이지 제목 아래에서 본문과 사이드바가 같은 기준선으로 시작하며, 설명용 홍보 문구를 자동으로 덧붙이지 않는다.

홈의 본문 구성은 각 모듈의 `theme/basic/assets/module.css`가 소유한다. 커뮤니티의 옅은 카드 표면은 해당 UI kit의 `card-soft-neutral` 컴포넌트가 소유하며 테마의 `--sr-surface-muted`를 따른다. 선택된 레이아웃 제공자의 shell과 메뉴 설정은 교체하지 않으며, 기본 content/community shell은 넓은 좌우 여백과 선 없는 상하단 구성을 사용한다. 다른 테마와 개별 게시판 스킨에 기본 홈 CSS를 강제로 적용하지 않는다.

기본 콘텐츠·커뮤니티 레이아웃의 푸터는 로고와 저작권을 브랜드 정보로, UI kit 링크와 화면 모드 선택을 도구로 묶는다. 넓은 화면에서는 두 묶음의 글자 기준선을 맞추고, 540px 이하에서는 도구를 아래 행으로 내려 좁은 폭에서도 정보 묶음을 유지한다. 모바일 도구의 클릭 영역은 높이 44px을 확보하며 키보드 포커스를 표시한다. 등록된 푸터 로고와 모바일 로고, 로고가 없을 때의 사이트 이름, 사업자 정보는 기존 설정을 따른다.

콘텐츠·커뮤니티 기본 레이아웃의 스크롤 메뉴는 페이지 최상단이 아니라 메뉴 바로 앞 헤더의 실제 하단 위치를 기준으로 상단 고정 상태를 판단한다. 상단 배너를 지나 메뉴가 화면 상단에 도달하기 전에는 숨기지 않으며, 도달 후 아래로 스크롤하면 숨기고 위로 스크롤하면 다시 표시한다. 이미지 로딩과 화면 크기 변경 시에도 현재 위치를 다시 확인한다.

기본 콘텐츠·커뮤니티 읽기 화면은 메인과 같은 90% 폭·최대 1640px, 767px 이하 좌우 20px 여백을 사용한다. 본문과 댓글 패널은 같은 열을 공유한다. 배너는 기존 메인의 banner 모듈 기본 표현을 사용하며, 메인·읽기별 폭이나 최대 높이를 별도로 강제하지 않는다. 기본 배너의 안쪽 여백은 16px, 아래 여백은 20px이며 이미지는 max-width: 100%, height: auto로 원래 비율에 따라 표시한다. 별도 180px·240px 높이 제한, 이미지 강제 확대, 배경 띠를 추가하지 않는다. 배너 출력 위치, 대상 매칭, 권한 및 댓글 처리 계약은 유지한다.

콘텐츠 기본 홈과 읽기의 사이드바는 같은 열 폭(218px, 1100px 이하 190px), 12px 요소 간격 및 850px/540px 반응형 전환을 공유한다. 사이드바 배너는 옆 항목의 높이만큼 늘어나지 않는다. 홈 전용 배너의 노출 여부는 기존 위치 계약을 유지하며 읽기에 복제하지 않는다.

콘텐츠·커뮤니티 기본 테마의 사이드 메뉴와 요약 영역은 섹션별 UI kit `card`로 구분한다. 카드 표면·테두리·모서리는 공통 UI kit를 따르고, 사이드바 안쪽 여백은 16px을 사용한다. 메인·읽기·작성 화면에 같은 카드 표현을 적용하며 기존 사이드바 폭과 독립 배너 크기는 유지한다.

사이드 카드 사이 간격은 12px이며 커뮤니티 카드에 예전 섹션 상단 margin을 중복 적용하지 않는다. 커뮤니티 읽기 사이드바의 왼쪽 구분선은 표시하지 않는다.

## 유료 콘텐츠 열람 확인

유료 콘텐츠의 차감 확인과 실행은 `GET/POST /content/access/confirm?id={content_id}`가 담당한다. 메인·그룹·연재 링크는 차감이 필요한 경우 이 페이지로 연결한다. 상세 URL 직접 접근도 열람권이 없으면 확인 페이지로 이동하며, 상세 POST는 차감을 실행하지 않는다. 확인 페이지에는 제목, 적용 금액·정책, 쿠폰·환전 선택과 취소/차감 버튼만 표시하고 본문·댓글은 출력하지 않는다. GET은 차감하지 않으며, CSRF와 명시적 확인을 통과한 POST만 기존 자산 처리 helper를 호출한다. 성공하면 상세로 redirect하고, 실패하면 같은 확인 페이지에서 오류와 갱신된 확인 정보를 표시한다. 최초 1회 열람권이 있으면 확인을 건너뛰며, 매 열람 정책의 단일 열람 허용 세션·요청 토큰·중복 차감 방지는 유지한다. 레이아웃 없는 콘텐츠도 차감 확인은 별도 페이지에서 처리하고 성공 후 원래 렌더러로 이동한다. 본인확인·성인확인은 상세와 확인 페이지에서 같은 helper로 검증한다.
