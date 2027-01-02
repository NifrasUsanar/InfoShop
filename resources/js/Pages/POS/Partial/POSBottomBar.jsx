import React from "react";
import { Tabs, Box, AppBar, Tab } from "@mui/material";
import axios from "axios";

export default function POSBottomBar({ setProducts, drawerWidth, categories, setTemplates, onViewModeChange, tabValue, onTabChange, embedded = false }) {

    const handleTabChange = async (event, newValue) => {
        onTabChange(newValue);

        if (newValue === 'template') {
            setProducts([]);
            const response = await axios.get(`/sale-templates`);
            setTemplates(response.data);
            if (onViewModeChange) onViewModeChange('products');
        }
        else {
            try {
                const response = await axios.post(`/pos/filter`, { category_id: newValue });
                setTemplates([])
                setProducts(response.data);
                if (onViewModeChange) onViewModeChange('products');
            } catch (error) {
                console.error("Error fetching products:", error);
            }
        }
    };

    const tabs = (
        <Tabs
            value={tabValue}
            onChange={handleTabChange}
            variant="scrollable"
            scrollButtons
            textColor="inherit"
            slotProps={{ indicator: { style: { backgroundColor: 'white' } } }}
        >
            <Tab label="Featured" value={0} />
            <Tab label="Group Items" value={'template'} />
            {categories.map((category) => (
                <Tab key={category.id} label={category.name} value={category.id} />
            ))}
        </Tabs>
    );

    if (embedded) {
        return (
            <Box
                sx={{
                    bgcolor: "primary.main",
                    color: "primary.contrastText",
                    borderRadius: 1,
                    px: 1,
                    mb: 1.5,
                }}
            >
                {tabs}
            </Box>
        );
    }

    return (
        <AppBar position="fixed" color="primary" sx={{ top: 'auto', bottom: 0, left: 0, width: { sm: `calc(100% - ${drawerWidth}px)` }, padding: 1 }}>
            {tabs}
        </AppBar>
    );
}
