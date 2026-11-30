# .ddev/.setup/project.sh — repo-owned customizations for `ddev install`
# (see project.sh.example).

# Test tools, so `ddev test` runs the extension's tests in every instance
# (testing-framework 8 for TYPO3 12, 9 for 13 and 14)
ADDITIONAL_PACKAGES=(
    'typo3/testing-framework:^8.2 || ^9.7'
)
